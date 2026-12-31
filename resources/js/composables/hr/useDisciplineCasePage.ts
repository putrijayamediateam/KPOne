import type { FormDataConvertible } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { csrf } from '@/components/hr/records/types';

/**
 * HR-10c one restricted discipline case page state: notes, the staff member's reply, linking a show-cause letter, files
 * and the one outcome. Every request, lock version and idempotency key of `pages/HR/DisciplineCase.vue` lives here.
 * Opening the page is recorded by the server before anything is sent; the allegation, entries and outcome come in the
 * props only for people the server allows. Files open only through the existing recorded links.
 */
export type LetterRef = { id: string; reference: string; void: boolean } | null;
export type LetterOption = {
    id: string;
    reference: string;
    issuedOn: string | null;
};
export type Entry = {
    kind: string;
    label: string;
    body: string | null;
    occurredOn: string | null;
    letter: LetterRef;
    file: { id: string; kind: string; bytes: number } | null;
    by: string;
    on: string | null;
};

export type LetterType = 'show_cause' | 'warning';

export type DisciplineCasePageProps = {
    case: {
        id: string;
        person: string;
        status: 'open' | 'closed';
        allegation: string | null;
        incidentOn: string;
        openedBy: string;
        openedOn: string | null;
        outcome: {
            code: string;
            label: string;
            letter: LetterRef;
            note: string | null;
            by: string;
            on: string | null;
        } | null;
        timeline: Entry[];
        showCauseLetters: LetterOption[];
        warningLetters: LetterOption[];
        outcomes: { code: string; label: string; needsLetter: boolean }[];
        workerId: string | null;
        letterTemplates: {
            id: string;
            type: LetterType;
            title: string;
            titleBm: string;
        }[];
        fileCount: number;
        limits: {
            note: number;
            reply: number;
            outcomeNote: number;
            files: number;
        };
        lockVersion: number;
        today: string;
    };
};

export function useDisciplineCasePage(props: DisciplineCasePageProps) {
    const page = usePage();
    // The list and tab this case was opened from; every action comes back to the same place.
    const tab = new URLSearchParams(page.url.split('?')[1]).get('tab');
    const leave = () =>
        router.get('/hr/discipline', tab ? { tab } : {}, {
            preserveScroll: true,
            preserveState: true,
        });
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const failure = computed(() => errors.value.case ?? errors.value.records);
    const isOpen = computed(() => props.case.status === 'open');
    const base = computed(() => `/hr/discipline/${props.case.id}`);
    const size = (bytes: number) =>
        bytes < 1024 * 1024
            ? `${Math.max(1, Math.round(bytes / 1024))} KB`
            : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    const textareaClass =
        'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive';
    const post = (
        path: string,
        data: Record<string, FormDataConvertible>,
        done: () => unknown,
        busy: { processing: boolean },
        forceFormData = false,
    ) => {
        busy.processing = true;
        router.post(
            `${base.value}/${path}`,
            { tab, ...data },
            {
                preserveScroll: true,
                forceFormData,
                onSuccess: done,
                onFinish: () => (busy.processing = false),
            },
        );
    };

    // ---- Note ----
    const note = reactive({
        open: false,
        text: '',
        key: crypto.randomUUID(),
        processing: false,
    });
    const addNote = (added?: () => unknown) =>
        post(
            'notes',
            { note: note.text, idempotency_key: note.key },
            () => {
                note.open = false;
                added?.();
                note.text = '';
                note.key = crypto.randomUUID();
            },
            note,
        );

    // ---- Reply ----
    const reply = reactive({
        open: false,
        text: '',
        receivedOn: props.case.today,
        key: crypto.randomUUID(),
        processing: false,
    });
    const addReply = (added?: () => unknown) =>
        post(
            'replies',
            {
                reply: reply.text,
                received_on: reply.receivedOn,
                idempotency_key: reply.key,
            },
            () => {
                reply.open = false;
                added?.();
                reply.text = '';
                reply.key = crypto.randomUUID();
            },
            reply,
        );

    // ---- Show-cause letter ----
    const link = reactive({
        open: false,
        letter: '',
        key: crypto.randomUUID(),
        processing: false,
    });
    const linkLetter = (added?: () => unknown) =>
        post(
            'show-cause',
            { letter_id: link.letter, idempotency_key: link.key },
            () => {
                link.open = false;
                added?.();
                link.letter = '';
                link.key = crypto.randomUUID();
            },
            link,
        );

    // ---- Issue a letter from the case ----
    const letter = reactive({
        open: false,
        type: 'show_cause' as LetterType,
        template: '',
        language: 'en',
        details: '',
        text: null as string | null,
        version: 0,
        error: '',
        key: '',
        processing: false,
    });
    const templates = computed(() =>
        props.case.letterTemplates.filter((t) => t.type === letter.type),
    );
    const startLetter = (type: LetterType) => {
        Object.assign(letter, {
            open: true,
            type,
            language: 'en',
            details: '',
            text: null,
            error: '',
            key: crypto.randomUUID(),
        });
        letter.template = templates.value[0]?.id ?? '';
    };
    // The preview comes from the server, so it is exactly what will be stored. Any change clears it.
    watch(
        () => [letter.template, letter.language, letter.details],
        () => Object.assign(letter, { text: null, error: '' }),
    );
    const previewLetter = async () => {
        const asked = [letter.template, letter.language, letter.details];
        Object.assign(letter, { processing: true, error: '' });

        try {
            const response = await fetch('/hr/letters/preview', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    worker_id: props.case.workerId,
                    template_id: letter.template,
                    language: letter.language,
                    details: letter.details,
                }),
            });
            const data = (await response.json().catch(() => ({}))) as {
                body?: string;
                templateVersion?: number;
                errors?: Record<string, string>;
            };

            // The form changed while the preview was on its way: this text is not what would be issued.
            if (
                asked.join('\n') !==
                [letter.template, letter.language, letter.details].join('\n')
            ) {
                return;
            }

            if (!response.ok || typeof data.body !== 'string') {
                letter.error =
                    Object.values(data.errors ?? {})[0] ??
                    'The preview could not be made. Reload the page.';

                return;
            }

            letter.text = data.body;
            letter.version = data.templateVersion ?? 0;
        } catch {
            letter.error =
                'The preview could not be made. Check your connection.';
        } finally {
            letter.processing = false;
        }
    };
    const issueLetter = (added?: () => unknown) =>
        post(
            'letters',
            {
                type: letter.type,
                template_id: letter.template,
                language: letter.language,
                details: letter.details,
                expected_template_version: letter.version,
                idempotency_key: letter.key,
            },
            () => {
                letter.open = false;
                added?.();
            },
            letter,
        );

    // ---- File ----
    const chooser = ref<{ clear: () => void } | null>(null);
    const upload = reactive({
        open: false,
        file: null as File | null,
        key: crypto.randomUUID(),
        processing: false,
    });
    const addFile = (added?: () => unknown) =>
        post(
            'files',
            { file: upload.file, idempotency_key: upload.key },
            () => {
                upload.open = false;
                added?.();
                upload.file = null;
                upload.key = crypto.randomUUID();

                chooser.value?.clear();
            },
            upload,
            true,
        );

    // ---- Outcome ----
    const outcome = reactive({
        open: false,
        code: '',
        letter: '',
        note: '',
        key: crypto.randomUUID(),
        processing: false,
    });
    const chosen = computed(() =>
        props.case.outcomes.find((o) => o.code === outcome.code),
    );
    const closeBlocked = computed(() =>
        !outcome.code
            ? 'Choose the outcome first.'
            : chosen.value?.needsLetter && !outcome.letter
              ? props.case.warningLetters.length
                  ? 'Choose the warning letter first.'
                  : 'Issue the warning letter in HR letters first.'
              : null,
    );
    // The shared confirm dialog has no disabled state, so a blocked confirm shows its reason instead of sending.
    const blockedShown = ref(false);
    const close = () => {
        if (closeBlocked.value) {
            blockedShown.value = true;

            return;
        }

        post(
            'close',
            {
                outcome: outcome.code,
                letter_id: chosen.value?.needsLetter ? outcome.letter : null,
                note: outcome.note,
                expected_lock_version: props.case.lockVersion,
                idempotency_key: outcome.key,
            },
            () => (outcome.open = false),
            outcome,
        );
    };

    return {
        errors,
        failure,
        leave,
        isOpen,
        base,
        size,
        textareaClass,
        note,
        addNote,
        reply,
        addReply,
        link,
        linkLetter,
        letter,
        templates,
        startLetter,
        previewLetter,
        issueLetter,
        chooser,
        upload,
        addFile,
        outcome,
        chosen,
        closeBlocked,
        blockedShown,
        close,
    };
}
