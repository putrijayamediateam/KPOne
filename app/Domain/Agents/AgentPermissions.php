<?php

namespace App\Domain\Agents;

/**
 * Agent platform wave 1 permissions (docs/agents/CONTRACT.md section 4). None of these is people or
 * access authority, so none belongs in PermissionCatalogue::AUTHORITY_OVER_PEOPLE_AND_ACCESS.
 */
final class AgentPermissions
{
    public const VIEW = 'ai_agents.view.organisation';

    public const MANAGE = 'ai_agents.manage.organisation';

    /** CHAT-IRIS-2: no page uses it since Ask KPJaya was removed; kept until the owner approves a migration that retires it. */
    public const ASSISTANT = 'ai_assistant.use.organisation';

    public const PROPOSALS_VIEW = 'ai_proposals.view.branch';

    public const DAILY_SUMMARY_VIEW = 'ai_daily_summary.view.branch';

    /** CN-1: the Director's own KPJaya connector (docs/agents/MCP-CONNECTOR-DESIGN.md section 5). Read-only totals. */
    public const CONNECTOR_USE = 'ai_connector.use.organisation';

    /** CHAT-1: the AI chatbox for the Director (docs/agents/AI-CHATBOX-DESIGN.md section 7). Read-only questions through the connector's tools. */
    public const CHAT_USE = 'ai_chat.use.organisation';

    /** CHAT-1: open other people's chatbox history, full text, organisation-wide; each open is audited (Iris roles, owner 2026-12-03). */
    public const CHAT_HISTORY = 'ai_chat.history.view.organisation';

    /**
     * Iris (owner, 2026-12-03, docs/agents/AI-CHATBOX-DESIGN.md section 0.6): every staff member may ask Iris, and gets answers only within
     * the permissions and branches they already hold. Not the waiting-room TV account, and not the locum, whose list is pinned by HR-PLAN 21.3.
     */
    public const CHAT_USE_OWN = 'ai_chat.use.own';

    /** Iris: free read-only SQL over the masked ai_read views (organisation-wide), Director and Finance Officer only. */
    public const CHAT_SQL = 'ai_chat.sql.organisation';

    /** Iris: other people's history, full text, only for staff of the branches the viewer works at (Branch Manager). */
    public const CHAT_HISTORY_BRANCH = 'ai_chat.history.view.branch';

    /** Iris: other people's history as metadata only (who, when, tools, refused), never the text (Technical Admin; AGENTS.md). */
    public const CHAT_HISTORY_METADATA = 'ai_chat.history.metadata.organisation';

    /** Roles that may ask Iris: every staff role except the TV account and the locum. */
    public const CHAT_USERS = [
        'director', 'resident_doctor', 'ca', 'ca_supervisor', 'panel_officer', 'finance_officer', 'administrator', 'branch_manager',
        'account_assistant', 'store_admin', 'business_development', 'marketing', 'hr_manager', 'technical_admin',
    ];

    /** @return array<string, list<string>> */
    public static function grants(): array
    {
        return [
            self::VIEW => ['director', 'administrator', 'technical_admin'],
            self::MANAGE => ['director'],
            self::ASSISTANT => ['director'],
            // Store Admin (owner, 22 Dec 2026, "dua2 saya okay dan approve"): sees the agent's restock card on Suggested order, as in the prototype.
            self::PROPOSALS_VIEW => ['director', 'ca_supervisor', 'finance_officer', 'store_admin'],
            self::DAILY_SUMMARY_VIEW => ['director', 'ca_supervisor', 'finance_officer', 'administrator'],
            self::CONNECTOR_USE => ['director'],
            self::CHAT_USE => ['director'],
            self::CHAT_HISTORY => ['director', 'finance_officer', 'store_admin', 'administrator', 'hr_manager'],
            self::CHAT_USE_OWN => self::CHAT_USERS,
            self::CHAT_SQL => ['director', 'finance_officer'],
            self::CHAT_HISTORY_BRANCH => ['branch_manager'],
            self::CHAT_HISTORY_METADATA => ['technical_admin'],
        ];
    }
}
