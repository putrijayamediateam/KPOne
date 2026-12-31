<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 28 Dec 2026: the HR Manager checks a credential they entered for someone else, but never their own (that stays in
 * guard_hr_credential_record). Everyone else still needs a second person. A CHECK cannot read roles, so the rule moves into
 * the trigger of 2026_12_28_100200; the rest of the CHECK is that of 2026_11_10_001500.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE hr_credential_records DROP CONSTRAINT hr_credential_records_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_credential_records ADD CONSTRAINT hr_credential_records_shape CHECK (
 version >= 1
 AND status IN ('waiting', 'accepted', 'rejected', 'replaced')
 AND (status = 'waiting') = (decided_by_user_id IS NULL)
 AND (decided_by_user_id IS NULL) = (decided_at IS NULL)
 AND (status = 'rejected') = (decision_reason IS NOT NULL)
 AND (decision_reason IS NULL OR decision_reason IN ('wrong_dates', 'not_readable', 'wrong_person', 'other'))
 AND (expires_on IS NULL OR issued_on IS NULL OR expires_on > issued_on)
 AND (reference_encrypted IS NULL) = (reference_last4 IS NULL)
 AND (document_id IS NOT NULL OR NOT document_created)
)
SQL);
        DB::statement('CREATE TRIGGER hr_credential_records_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id ON hr_credential_records FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision()');
    }

    public function down(): void {} // Records already checked by the HR Manager who entered them stay valid.
};
