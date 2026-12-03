-- The 20 KPOne ai_read views as plain tables, for the Iris slice 0 round 2 SQL test (invented data only).
-- Generated on 2026-12-03 from database/migrations (create_ai_read_schema and later changes) migrated into an empty
-- PostgreSQL database: column names, types and comments are the real ones; there is no view logic and no data.
-- Regenerate after any migration that changes an ai_read view.

CREATE SCHEMA ai_read;

CREATE TABLE ai_read.branches (
    id bigint,
    code varchar,
    name varchar,
    timezone varchar,
    is_active boolean
);
COMMENT ON TABLE ai_read.branches IS 'Clinic branches.';
COMMENT ON COLUMN ai_read.branches.timezone IS 'IANA time zone used for the branch-local day.';

CREATE TABLE ai_read.consultation_diagnoses (
    id bigint,
    clinical_encounter_id bigint,
    position smallint,
    is_primary boolean,
    diagnosis_code varchar,
    code_system varchar
);
COMMENT ON TABLE ai_read.consultation_diagnoses IS 'Coded diagnoses per consultation; diagnosis text is not included.';

CREATE TABLE ai_read.consultations (
    id bigint,
    visit_id bigint,
    branch_id bigint,
    attending_clinician_user_id bigint,
    status varchar,
    started_at timestamp,
    diagnosis_count bigint,
    primary_diagnosis_code varchar,
    has_vitals boolean,
    medicine_order_count bigint,
    service_order_count bigint
);
COMMENT ON TABLE ai_read.consultations IS 'Consultations in structured form: status, times, codes and counts; no clinical text.';
COMMENT ON COLUMN ai_read.consultations.primary_diagnosis_code IS 'Code of the primary diagnosis when one was coded; diagnosis text is not included.';

CREATE TABLE ai_read.dispensary_cases (
    id bigint,
    visit_id bigint,
    branch_id bigint,
    case_type varchar,
    status varchar,
    received_at timestamp,
    started_at timestamp,
    completed_at timestamp
);
COMMENT ON TABLE ai_read.dispensary_cases IS 'Dispensary cases (consultation and OTC).';

CREATE TABLE ai_read.dispensary_items (
    id bigint,
    dispensary_case_id bigint,
    branch_id bigint,
    medicine_catalogue_item_id bigint,
    medicine_code varchar,
    medicine_name varchar,
    strength varchar,
    dosage_form varchar,
    unit varchar,
    quantity_ordered numeric,
    quantity_dispensed numeric,
    status varchar,
    source varchar,
    change_state varchar
);
COMMENT ON TABLE ai_read.dispensary_items IS 'Medicines per dispensary case: catalogue identity and quantities; no directions or precautions.';
COMMENT ON COLUMN ai_read.dispensary_items.source IS 'doctor (ordered) or ca (added at Dispensary).';

CREATE TABLE ai_read.inventory_stock (
    id bigint,
    branch_id bigint,
    location_code varchar,
    location_type varchar,
    sku_code varchar,
    item_code varchar,
    generic_name varchar,
    brand_name varchar,
    batch_number varchar,
    expiry_date date,
    quantity numeric,
    stock_unit varchar
);
COMMENT ON TABLE ai_read.inventory_stock IS 'Current stock on hand per location, SKU and batch.';
COMMENT ON COLUMN ai_read.inventory_stock.quantity IS 'Quantity in the SKU stock unit, three decimals.';

CREATE TABLE ai_read.invoice_lines (
    id bigint,
    invoice_id bigint,
    line_type varchar,
    code varchar,
    display_name varchar,
    unit varchar,
    quantity numeric,
    unit_price_sen bigint,
    line_total_sen bigint
);
COMMENT ON TABLE ai_read.invoice_lines IS 'Invoice lines; amounts in sen.';

CREATE TABLE ai_read.invoices (
    id bigint,
    invoice_number varchar,
    branch_id bigint,
    patient_id bigint,
    visit_id bigint,
    status varchar,
    currency varchar,
    subtotal_sen bigint,
    total_sen bigint,
    finalized_at timestamp,
    voided_at timestamp
);
COMMENT ON TABLE ai_read.invoices IS 'Invoices; amounts in sen. Notes and Bill to are not included.';
COMMENT ON COLUMN ai_read.invoices.total_sen IS 'Invoice total in sen (100 sen = RM 1).';

CREATE TABLE ai_read.medicines (
    id bigint,
    code varchar,
    display_name varchar,
    generic_name varchar,
    strength_text varchar,
    dosage_form varchar,
    category varchar,
    is_controlled boolean,
    is_active boolean
);
COMMENT ON TABLE ai_read.medicines IS 'Medicine catalogue.';

CREATE TABLE ai_read.panel_claims (
    id bigint,
    branch_id bigint,
    invoice_id bigint,
    invoice_number varchar,
    visit_number varchar,
    patient_id bigint,
    panel_id bigint,
    panel_name varchar,
    visit_date date,
    invoice_total_sen bigint,
    claim_amount_sen bigint,
    accepted_amount_sen bigint,
    status varchar,
    created_at timestamp
);
COMMENT ON TABLE ai_read.panel_claims IS 'Panel claims; amounts in sen. Patient names, member references and remarks are not included.';

CREATE TABLE ai_read.panel_responsibilities (
    id bigint,
    invoice_id bigint,
    branch_id bigint,
    panel_id bigint,
    amount_sen bigint,
    status varchar,
    approved_at timestamp
);
COMMENT ON TABLE ai_read.panel_responsibilities IS 'Panel shares of invoices (coverage allocations); amounts in sen.';

CREATE TABLE ai_read.panels (
    id bigint,
    code varchar,
    name varchar,
    panel_type varchar,
    claim_due_days smallint,
    is_active boolean
);
COMMENT ON TABLE ai_read.panels IS 'Panels (corporate and TPA). Contact details are not included.';

CREATE TABLE ai_read.patients (
    id bigint,
    patient_number varchar,
    initials text,
    identifier_type varchar,
    identifier_last4 text,
    sex varchar,
    nationality_code char(2),
    has_guardian_contact boolean,
    created_at timestamp
);
COMMENT ON TABLE ai_read.patients IS 'Patients, masked: initials and the last 4 identifier characters only.';
COMMENT ON COLUMN ai_read.patients.patient_number IS 'KP number; open the patient in KPOne by this number to see details.';
COMMENT ON COLUMN ai_read.patients.initials IS 'Initials of the registered name, e.g. A. B.';
COMMENT ON COLUMN ai_read.patients.identifier_last4 IS 'Last 4 characters of the current NRIC or passport number; fully masked when shorter than 8.';

CREATE TABLE ai_read.payment_allocations (
    id bigint,
    payment_id bigint,
    invoice_id bigint,
    amount_sen bigint
);
COMMENT ON TABLE ai_read.payment_allocations IS 'How receipts are allocated to invoices; amounts in sen.';

CREATE TABLE ai_read.payment_refunds (
    id bigint,
    payment_id bigint,
    branch_id bigint,
    payment_method_name varchar,
    amount_sen bigint,
    reason_code varchar,
    paid_out_at timestamptz
);
COMMENT ON TABLE ai_read.payment_refunds IS 'Refunds paid out; amounts in sen.';
COMMENT ON COLUMN ai_read.payment_refunds.reason_code IS 'Controlled refund reason code.';

CREATE TABLE ai_read.payments (
    id bigint,
    receipt_number varchar,
    branch_id bigint,
    patient_id bigint,
    payment_method_code varchar,
    payment_method_name varchar,
    amount_sen bigint,
    currency varchar,
    status varchar,
    received_at timestamp
);
COMMENT ON TABLE ai_read.payments IS 'Patient receipts; amounts in sen. Payment references are not included.';
COMMENT ON COLUMN ai_read.payments.payment_method_code IS 'Payment method code, e.g. CASH.';

CREATE TABLE ai_read.queue_entries (
    queue_kind text,
    id bigint,
    visit_id bigint,
    branch_id bigint,
    operational_date date,
    queue_number bigint,
    status varchar,
    queued_at timestamp,
    called_at timestamp,
    removed_at timestamp
);
COMMENT ON TABLE ai_read.queue_entries IS 'Consultation (A numbers) and OTC (B numbers) queue entries.';
COMMENT ON COLUMN ai_read.queue_entries.queue_kind IS 'consultation or otc.';
COMMENT ON COLUMN ai_read.queue_entries.operational_date IS 'Branch-local clinic day.';

CREATE TABLE ai_read.staff (
    id bigint,
    display_name varchar,
    roles text,
    is_active boolean
);
COMMENT ON TABLE ai_read.staff IS 'Staff directory: display name and roles only.';
COMMENT ON COLUMN ai_read.staff.roles IS 'Comma-separated role codes, e.g. ca, resident_doctor.';

CREATE TABLE ai_read.stock_movements (
    id bigint,
    occurred_at timestamp,
    movement_type varchar,
    sku_code varchar,
    batch_number varchar,
    source_location_id bigint,
    destination_location_id bigint,
    quantity numeric,
    unit_cost_sen bigint,
    cost_total_sen bigint,
    cost_source varchar
);
COMMENT ON TABLE ai_read.stock_movements IS 'Stock ledger movements. Check cost_source before treating any cost as actual.';
COMMENT ON COLUMN ai_read.stock_movements.unit_cost_sen IS 'Cost per stock unit in sen. Actual only when cost_source is actual; the purchase order estimate when cost_source is estimate. When cost_source is empty: a purchase receipt recorded before STK-10B (origin unknown), or not a purchase receipt (for example an opening balance, whose unit cost staff entered).';
COMMENT ON COLUMN ai_read.stock_movements.cost_total_sen IS 'Total paid for the whole received lot in sen, when entered at receiving (cost_source is then actual and unit_cost_sen is empty). Do not multiply it by quantity.';
COMMENT ON COLUMN ai_read.stock_movements.cost_source IS 'actual or estimate on purchase receipts from STK-10B on; empty on older purchase receipts and on every other movement type.';

CREATE TABLE ai_read.visits (
    id bigint,
    visit_number varchar,
    branch_id bigint,
    patient_id bigint,
    visit_type varchar,
    status varchar,
    priority varchar,
    intake_purpose varchar,
    coverage_type varchar,
    panel_id bigint,
    assigned_doctor_user_id bigint,
    registered_at timestamp,
    completed_at timestamp,
    cancelled_at timestamp
);
COMMENT ON TABLE ai_read.visits IS 'Visits (registrations). Visit reasons and cancellation reasons are not included.';
COMMENT ON COLUMN ai_read.visits.visit_type IS 'consultation or otc.';
COMMENT ON COLUMN ai_read.visits.registered_at IS 'UTC timestamp.';
