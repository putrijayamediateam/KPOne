<?php

namespace App\Providers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\Ask\AskSwitch;
use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\Providers\ConfiguredChatModel;
use App\Domain\Agents\Connector\ConnectorTools;
use App\Domain\Agents\Health\SystemHealthTool;
use App\Domain\Agents\Proposals\ProposalPreparers;
use App\Domain\Agents\Tools\AgentToolRegistry;
use App\Domain\Audit\AccessChangeActorContext;
use App\Domain\Audit\Listeners\RecordAccessChanges;
use App\Domain\Audit\Listeners\RecordAuthenticationEvents;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Models\DispensaryItemException;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Policies\ClinicalEncounterPolicy;
use App\Domain\Identity\Policies\StaffPolicy;
use App\Domain\Organisation\Inventory\Services\InventoryProposalPreparer;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Domain\Organisation\Policies\BranchPolicy;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\PublicIntakeSession;
use App\Domain\Patient\Policies\PatientPolicy;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Policies\QueueEntryPolicy;
use App\Domain\Queue\Readiness\CallHoldService;
use App\Domain\Queue\Treatment\TreatmentStepService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Policies\VisitPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as MatchedRoute;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\Compilers\BladeCompiler;
use Laravel\Passport\Passport;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(AccessChangeActorContext::class);
        // CHAT-1 / Iris: the one model adapter named by config/ai_chat.php (tests bind a fake).
        $this->app->bind(ChatModel::class, fn (): ChatModel => ConfiguredChatModel::make());
        $this->app->scoped(BranchAccessService::class);
        // AG-10: the tenth agent data source joins the registry by tag (AgentToolRegistry stays unchanged).
        $this->app->tag([SystemHealthTool::class], AgentToolRegistry::TAG);
        // STK-41: approving a transfer or restock suggestion may prepare an Inventory record (behind agents.prepare_enabled).
        $this->app->tag([InventoryProposalPreparer::class], ProposalPreparers::TAG);
        // CN-1: the connector's data sources join the registry by tag (AgentToolRegistry stays unchanged).
        $this->app->tag(ConnectorTools::classes(), AgentToolRegistry::TAG);
        // CN-1: Passport's own routes are off; routes/ai.php registers the few OAuth routes behind the kill switch and
        // the connector permission. This must run before any provider boots.
        Passport::ignoreRoutes();
    }

    /**
     * OPT-1: `php artisan optimize` failed at its views step with "Unable to locate a class or view for component
     * [inertia::app]". `route:cache` boots a fresh application, which becomes `Container::getInstance()`, then points
     * the facades back at the original one; `view:cache` then compiles with the fresh application's Blade compiler,
     * while inertia-laravel registers its `inertia` component namespace through the Blade facade, on the original
     * compiler. Registering the namespace on each compiler instance itself works in every order; the rendered page is
     * unchanged. Remove this once inertia-laravel registers it on the compiler it is given (or Laravel's route:cache
     * restores the container instance).
     */
    private function registerInertiaBladeComponents(): void
    {
        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade): void {
            $blade->componentNamespace('Inertia\\View\\Components', 'inertia');
        });
    }

    /** CN-1: the consent screen and token lifetimes (design note section 4): 1 hour access, 30 days refresh. */
    private function configureConnectorOAuth(): void
    {
        Passport::authorizationView(fn (array $parameters) => response()->view('connector.authorize', $parameters));
        // CHAT-2: the extra token scope for save_answer exists only while "Ask through Claude" is switched on at boot.
        if (config('agents.ask_claude_enabled') && config('agents.connector_enabled')) {
            Passport::tokensCan(['mcp:use' => 'Use MCP server', AskSwitch::SCOPE => 'Save one answer to a question asked in KPJaya']);
        }
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerInertiaBladeComponents();
        $this->configureConnectorOAuth();
        RateLimiter::for('patient-report-views', fn (Request $request) => Limit::perMinute(60)->by('patient-reports:'.$request->user()?->organisation_id.':'.$request->user()?->id));
        RateLimiter::for('patient-whatsapp', fn (Request $request) => Limit::perMinute(20)->by('patient-whatsapp:'.$request->user()?->id));
        RateLimiter::for('reports-downloads', fn (Request $request) => Limit::perMinute(10)->by('reports:'.$request->user()?->organisation_id.':'.$request->user()?->id));
        QueueEntry::updating(fn (QueueEntry $entry) => app(CallHoldService::class)->leavingWaiting($entry));
        QueueEntry::updating(fn (QueueEntry $entry) => app(TreatmentStepService::class)->leavingServing($entry));
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAuditListeners();
        $this->configurePublicCheckInRateLimiting();
        if (! $this->app->environment(['local', 'testing'])
            && in_array('*', config('public-intake.trusted_proxies', []), true)) {
            throw new \LogicException('Wildcard trusted proxies are forbidden for public patient intake.');
        }

        Route::bind('patient', function (string $value): Patient {
            $actor = request()->user();

            return Patient::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('patient_number', $value)
                ->firstOrFail();
        });

        Route::bind('visit', function (string $value): Visit {
            $actor = request()->user();
            $branch = app(BranchAccessService::class)->activeBranch($actor);
            abort_if($branch === null, 404);

            return Visit::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('branch_id', $branch->id)
                ->where('visit_number', $value)
                ->firstOrFail();
        });

        // Historical clinical continuity is organisation-scoped after an
        // explicit clinical relationship check. It therefore cannot use the
        // active-branch Visit binding used by operational Visit routes.
        Route::bind('historicalVisit', function (string $value): Visit {
            $actor = request()->user();

            return Visit::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('visit_number', $value)
                ->firstOrFail();
        });

        Route::bind('dispensaryCase', function (string $value, MatchedRoute $route): DispensaryCase {
            $actor = request()->user();

            // DSP-25: the Director's read-only review opens a case at any branch of the organisation (page review B3, 4 Dec 2026);
            // DispensaryReviewService::open still checks the permission and the organisation, and records every open.
            if ($route->getName() === 'dispensary.review') {
                return DispensaryCase::query()->where('public_id', $value)->where('organisation_id', $actor->organisation_id)->firstOrFail();
            }

            $branch = app(BranchAccessService::class)->activeBranch($actor);
            abort_if($branch === null, 404);

            return DispensaryCase::query()->where('public_id', $value)->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->firstOrFail();
        });
        Route::bind('item', fn (string $value): DispensaryItem => DispensaryItem::query()->where('public_id', $value)->where('organisation_id', request()->user()->organisation_id)->firstOrFail());
        Route::bind('exception', fn (string $value): DispensaryItemException => DispensaryItemException::query()->where('public_id', $value)->where('organisation_id', request()->user()->organisation_id)->firstOrFail());
    }

    private function configurePublicCheckInRateLimiting(): void
    {
        RateLimiter::for('public-checkin-view', function (Request $request): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(300)->by($ip),
            ];
        });

        // HR-13: the public job-application form. Per IP, and a cap for the whole form so a flood cannot fill the disk.
        RateLimiter::for('hr-applications-view', fn (Request $request): array => [Limit::perMinute(60)->by('hr-apply-view:'.$request->ip())]);
        RateLimiter::for('hr-applications-submit', fn (Request $request): array => [
            Limit::perMinute(3)->by('hr-apply:'.$request->ip()),
            Limit::perHour(10)->by('hr-apply-hour:'.$request->ip()),
            Limit::perHour(100)->by('hr-apply-all'),
        ]);
        // HR-17b: the candidate's private link page. Per IP, and the exchange of a link for its cookie is tighter.
        RateLimiter::for('hr-applications-status', fn (Request $request): array => [Limit::perMinute(60)->by('hr-status:'.$request->ip())]);
        RateLimiter::for('hr-applications-link', fn (Request $request): array => [
            Limit::perMinute(10)->by('hr-link:'.$request->ip()),
            Limit::perHour(60)->by('hr-link-hour:'.$request->ip()),
        ]);
        RateLimiter::for('public-intake-exchange', fn (Request $request): array => $this->publicLinkExchangeLimits($request));
        RateLimiter::for('public-intake-submit', function (Request $request): array {
            $context = $this->publicIntakeSessionContext($request);
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(10)->by($ip),
                Limit::perMinute(5)->by($ip.'|'.$context['key']),
                Limit::perMinute(60)->by($context['branch']),
                Limit::perMinute(3)->by('submission:'.$context['key']),
            ];
        });
        RateLimiter::for('public-intake-status', function (Request $request): array {
            $context = $this->publicIntakeSessionContext($request, statusOnly: true);
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(120)->by($ip),
                Limit::perMinute(30)->by($ip.'|'.$context['key']),
                Limit::perMinute(120)->by($context['key']),
                Limit::perMinute(1000)->by($context['branch']),
            ];
        });
    }

    /** @return array<int, Limit> */
    private function publicLinkExchangeLimits(Request $request): array
    {
        $rawToken = $request->input('link_token');
        $tokenKey = hash('sha256', is_string($rawToken) ? $rawToken : '');
        $ip = (string) $request->ip();
        $branchId = PublicCheckInLink::query()
            ->where('token_hash', $tokenKey)
            ->value('branch_id');
        $branchKey = $branchId ? 'branch:'.$branchId : 'invalid:'.$tokenKey;

        return [
            Limit::perMinute(20)->by($ip),
            Limit::perMinute(10)->by($ip.'|'.$tokenKey),
            Limit::perMinute(100)->by($branchKey),
        ];
    }

    /** @return array{key: string, branch: string} */
    private function publicIntakeSessionContext(Request $request, bool $statusOnly = false): array
    {
        $statusCookieName = config('public-intake.status_cookie');
        $submissionCookieName = config('public-intake.submission_cookie');
        $statusCookie = is_string($statusCookieName) ? $request->cookie($statusCookieName) : null;
        $submissionCookie = is_string($submissionCookieName) ? $request->cookie($submissionCookieName) : null;
        $statusReceipt = is_string($statusCookie) ? $statusCookie : '';
        $nonce = ! $statusOnly && is_string($submissionCookie) ? $submissionCookie : '';
        $digest = hash('sha256', $nonce !== '' ? $nonce : $statusReceipt);
        $session = null;
        if ($nonce !== '') {
            $session = PublicIntakeSession::query()->where('nonce_digest', $digest)->first(['id', 'branch_id']);
        }
        if ($session === null && $statusReceipt !== '') {
            $digest = hash('sha256', $statusReceipt);
            $session = PublicIntakeSession::query()
                ->where('status_receipt_digest', $digest)
                ->first(['id', 'branch_id']);
        }

        return [
            'key' => 'intake-session:'.($session ? $session->id : 'invalid:'.$digest),
            'branch' => $session ? 'branch:'.$session->branch_id : 'invalid:'.$digest,
        ];
    }

    protected function configureAuthorization(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(ClinicalEncounter::class, ClinicalEncounterPolicy::class);
        Gate::policy(User::class, StaffPolicy::class);
        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(QueueEntry::class, QueueEntryPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);
    }

    protected function configureAuditListeners(): void
    {
        Event::listen(Login::class, [RecordAuthenticationEvents::class, 'login']);
        Event::listen(Logout::class, [RecordAuthenticationEvents::class, 'logout']);
        Event::listen(Failed::class, [RecordAuthenticationEvents::class, 'failed']);
        Event::listen(RoleAttachedEvent::class, [RecordAccessChanges::class, 'roleAttached']);
        Event::listen(RoleDetachedEvent::class, [RecordAccessChanges::class, 'roleDetached']);
        Event::listen(PermissionAttachedEvent::class, [RecordAccessChanges::class, 'permissionAttached']);
        Event::listen(PermissionDetachedEvent::class, [RecordAccessChanges::class, 'permissionDetached']);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
