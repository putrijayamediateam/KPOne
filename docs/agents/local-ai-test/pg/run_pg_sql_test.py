#!/usr/bin/env python3
"""Slice 0 round 2 SQL test for Iris: the real ai_read schema in PostgreSQL (analysis only, outside KPOne's code).

Creates a disposable PostgreSQL database (default name kpone_iris_sql_test; it is dropped and rebuilt on every run),
loads ai_read_schema.sql (the 20 ai_read views as plain tables, real column names and comments), fills it with invented
rows (fixed seed), then asks each local model to answer the questions in pg_sql_items.json with one query. Each query runs
in a READ ONLY transaction with a 10-second timeout, and the result is compared with the reference answer.

Needs: Python 3 (standard library only), the psql/createdb/dropdb commands and a local PostgreSQL server, and Ollama.
It reads nothing from KPOne's database and sends nothing anywhere except to the local Ollama address.

    python3 run_pg_sql_test.py --self-check            # no model: checks the kit and the database
    python3 run_pg_sql_test.py                         # gpt-oss:20b
    python3 run_pg_sql_test.py --models gpt-oss:20b gemma4:12b
"""
import argparse
import csv
import json
import os
import platform
import random
import re
import subprocess
import sys
import time
import urllib.error
from datetime import date, datetime, timedelta

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
from run_sql_test import call, compare, extract, ollama_ps  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
DEFAULT_MODELS = ["gpt-oss:20b"]
UNIT, RECORD = "\x1f", "\x1e"
WORDS = ["One", "Two", "Three", "Four", "Five", "Six", "Seven", "Eight", "Nine", "Ten", "Eleven", "Twelve"]
MEDICINES = [  # code, name, generic, strength, form, unit price sen, typical qty, weight
    ("M001", "Paracetamol 500 mg", "paracetamol", "500 mg", "tablet", 20, 20, 30),
    ("M002", "Chlorpheniramine 4 mg", "chlorpheniramine", "4 mg", "tablet", 15, 15, 14),
    ("M003", "Amoxicillin 250 mg", "amoxicillin", "250 mg", "capsule", 60, 21, 12),
    ("M004", "Loratadine 10 mg", "loratadine", "10 mg", "tablet", 50, 10, 10),
    ("M005", "Omeprazole 20 mg", "omeprazole", "20 mg", "capsule", 80, 14, 9),
    ("M006", "Ibuprofen 400 mg", "ibuprofen", "400 mg", "tablet", 30, 15, 8),
    ("M007", "Cetirizine 10 mg", "cetirizine", "10 mg", "tablet", 40, 10, 7),
    ("M008", "Metformin 500 mg", "metformin", "500 mg", "tablet", 25, 60, 5),
    ("M009", "Salbutamol inhaler", "salbutamol", "100 mcg", "inhaler", 1800, 1, 3),
    ("M010", "Oral rehydration salts", "oral rehydration salts", "sachet", "powder", 120, 5, 2),
]
DIAGNOSES = ["J06.9", "A09", "R50.9", "K30", "M54.5", "I10", "E11.9", "J02.9", "L30.9", "H10.9"]


def psql(args, db, sql=None, check=True):
    cmd = ["psql", "-X", "-q", "-v", "ON_ERROR_STOP=1", "-h", args.pg_host, "-p", str(args.pg_port), "-d", db]
    if args.pg_user:
        cmd += ["-U", args.pg_user]
    return subprocess.run(cmd + ["-A", "-t", "-F", UNIT, "-R", RECORD], input=sql, capture_output=True, text=True, check=check)


def admin(args, tool, db):
    cmd = [tool, "-h", args.pg_host, "-p", str(args.pg_port)] + (["-U", args.pg_user] if args.pg_user else [])
    subprocess.run(cmd + ([db, "--if-exists"] if tool == "dropdb" else [db]), check=True, capture_output=True, text=True)


def columns_of(schema_sql):
    tables = {}
    for name, body in re.findall(r"CREATE TABLE ai_read\.(\w+) \((.*?)\n\);", schema_sql, flags=re.S):
        tables[name] = [line.strip().split()[0] for line in body.strip().splitlines()]
    return tables


def generate():
    rng = random.Random(20260203)
    rows = {t: [] for t in ["branches", "staff", "patients", "panels", "medicines", "visits", "queue_entries", "consultations",
                           "consultation_diagnoses", "dispensary_cases", "dispensary_items", "invoices", "invoice_lines",
                           "panel_responsibilities", "panel_claims", "payments", "payment_allocations", "payment_refunds",
                           "inventory_stock"]}
    tz = "Asia/Kuala_Lumpur"
    for n in (1, 2, 3):
        rows["branches"].append(dict(id=n, code=f"DB{n}", name=f"Demo Branch {WORDS[n - 1]}", timezone=tz, is_active=True))
    for n in range(1, 6):
        rows["staff"].append(dict(id=n, display_name=f"Demo Doctor {WORDS[n - 1]}", roles="resident_doctor", is_active=True))
    for n in range(6, 12):
        rows["staff"].append(dict(id=n, display_name=f"Demo CA {WORDS[n - 6]}", roles="ca", is_active=True))
    rows["staff"].append(dict(id=12, display_name="Demo Director", roles="director", is_active=True))
    letters = "ABCDEFGHIJKLMNOPRSTUZ"
    for n in range(1, 501):
        rows["patients"].append(dict(id=n, patient_number=f"KP{n:06d}", initials=f"{rng.choice(letters)}. {rng.choice(letters)}.",
                                     identifier_type="nric", identifier_last4="••••" + f"{rng.randint(0, 9999):04d}",
                                     sex=rng.choice("MF"), nationality_code="MY", has_guardian_contact=False,
                                     created_at="2025-06-01 02:00:00"))
    for n, kind in zip((1, 2, 3, 4), ("tpa", "direct_company", "tpa", "direct_company")):
        rows["panels"].append(dict(id=n, code=f"DP{'ABCD'[n - 1]}", name=f"Demo Panel {'ABCD'[n - 1]}", panel_type=kind,
                                   claim_due_days=30, is_active=True))
    for n, (code, name, generic, strength, form, *_rest) in enumerate(MEDICINES, start=1):
        rows["medicines"].append(dict(id=n, code=code, display_name=name, generic_name=generic, strength_text=strength,
                                      dosage_form=form, category="general", is_controlled=False, is_active=True))
    doctors = {1: [1, 2], 2: [3, 4], 3: [5, 1]}
    ids = dict(visit=0, queue=0, cons=0, diag=0, case=0, item=0, inv=0, line=0, resp=0, claim=0, pay=0, alloc=0)
    numbers = {}
    day = date(2026, 1, 1)
    while day <= date(2026, 3, 1):
        for branch in (1, 2, 3):
            for _ in range(3 if day == date(2026, 3, 1) else rng.randint(8, 20)):
                ids["visit"] += 1
                vid = ids["visit"]
                if rng.random() < 0.08 or day == date(2026, 3, 1):
                    local = datetime(day.year, day.month, day.day, rng.randint(0, 1), rng.randint(0, 59), rng.randint(0, 59))
                else:
                    local = datetime(day.year, day.month, day.day, rng.randint(8, 22), rng.randint(0, 59), rng.randint(0, 59))
                registered = local - timedelta(hours=8)
                kind = "consultation" if rng.random() < 0.8 else "otc"
                cancelled = rng.random() < 0.05
                panel = rng.choices([1, 2, 3, 4], weights=[45, 25, 20, 10])[0] if rng.random() < 0.25 else None
                patient = rng.randint(1, 500)
                doctor = rng.choices(doctors[branch], weights=[3, 2])[0] if kind == "consultation" else None
                done = registered + timedelta(minutes=rng.randint(30, 80))
                rows["visits"].append(dict(id=vid, visit_number=f"V{vid:07d}", branch_id=branch, patient_id=patient, visit_type=kind,
                                           status="cancelled" if cancelled else "completed", priority="normal", intake_purpose="walk_in",
                                           coverage_type="panel" if panel else "self_pay", panel_id=panel, assigned_doctor_user_id=doctor,
                                           registered_at=fmt(registered), completed_at=None if cancelled else fmt(done),
                                           cancelled_at=fmt(registered + timedelta(minutes=5)) if cancelled else None))
                key = (branch, day, kind)
                numbers[key] = numbers.get(key, 0) + 1
                ids["queue"] += 1
                called = registered + timedelta(minutes=rng.randint(5, 50)) if kind == "consultation" and not cancelled else None
                rows["queue_entries"].append(dict(queue_kind=kind, id=ids["queue"], visit_id=vid, branch_id=branch, operational_date=day.isoformat(),
                                                  queue_number=numbers[key], status="removed", queued_at=fmt(registered),
                                                  called_at=fmt(called) if called else None, removed_at=fmt(done)))
                if cancelled:
                    continue
                if kind == "consultation":
                    ids["cons"] += 1
                    codes = rng.sample(DIAGNOSES, rng.randint(1, 2))
                    rows["consultations"].append(dict(id=ids["cons"], visit_id=vid, branch_id=branch, attending_clinician_user_id=doctor,
                                                      status="in_progress", started_at=fmt(called), diagnosis_count=len(codes),
                                                      primary_diagnosis_code=codes[0], has_vitals=True, medicine_order_count=0, service_order_count=0))
                    for position, code in enumerate(codes, start=1):
                        ids["diag"] += 1
                        rows["consultation_diagnoses"].append(dict(id=ids["diag"], clinical_encounter_id=ids["cons"], position=position,
                                                                   is_primary=position == 1, diagnosis_code=code, code_system="ICD-10"))
                ids["case"] += 1
                case = ids["case"]
                rows["dispensary_cases"].append(dict(id=case, visit_id=vid, branch_id=branch, case_type=kind, status="completed",
                                                     received_at=fmt(done - timedelta(minutes=15)), started_at=fmt(done - timedelta(minutes=10)),
                                                     completed_at=fmt(done)))
                ids["inv"] += 1
                inv = ids["inv"]
                total = 0
                lines = []
                if kind == "consultation":
                    lines.append(("service", "CONSULT", "Consultation fee", "visit", 1, 3000))
                for n in rng.sample(range(len(MEDICINES)), rng.randint(1, 3 if kind == "consultation" else 2)):
                    code, name, _g, strength, form, price, typical, _w = MEDICINES[n]
                    qty = max(1, int(typical * rng.uniform(0.5, 1.5))) if typical > 1 else 1
                    status = "dispensed" if rng.random() > 0.03 else "pending"
                    ids["item"] += 1
                    rows["dispensary_items"].append(dict(id=ids["item"], dispensary_case_id=case, branch_id=branch, medicine_catalogue_item_id=n + 1,
                                                         medicine_code=code, medicine_name=name, strength=strength, dosage_form=form, unit=form,
                                                         quantity_ordered=qty, quantity_dispensed=qty if status == "dispensed" else None, status=status,
                                                         source="doctor" if kind == "consultation" else "ca", change_state="unchanged"))
                    if status == "dispensed":
                        lines.append(("medicine", code, name, form, qty, price))
                for line_type, code, name, unit, qty, price in lines:
                    ids["line"] += 1
                    total += qty * price
                    rows["invoice_lines"].append(dict(id=ids["line"], invoice_id=inv, line_type=line_type, code=code, display_name=name, unit=unit,
                                                      quantity=qty, unit_price_sen=price, line_total_sen=qty * price))
                voided = rng.random() < 0.03
                rows["invoices"].append(dict(id=inv, invoice_number=f"INV{inv:07d}", branch_id=branch, patient_id=patient, visit_id=vid,
                                             status="voided" if voided else "finalized", currency="MYR", subtotal_sen=total, total_sen=total,
                                             finalized_at=fmt(done), voided_at=fmt(done + timedelta(hours=1)) if voided else None))
                if voided:
                    continue
                if panel:
                    ids["resp"] += 1
                    rows["panel_responsibilities"].append(dict(id=ids["resp"], invoice_id=inv, branch_id=branch, panel_id=panel, amount_sen=total,
                                                               status="approved", approved_at=fmt(done)))
                    weights = [70, 5, 5, 20, 0] if day.month == 1 else [10, 0, 10, 50, 30]
                    status = rng.choices(["paid", "partially_paid", "queried", "submitted", "prepared"], weights=weights)[0]
                    ids["claim"] += 1
                    accepted = total if status == "paid" else (total * 8 // 10 if status == "partially_paid" else None)
                    rows["panel_claims"].append(dict(id=ids["claim"], branch_id=branch, invoice_id=inv, invoice_number=f"INV{inv:07d}",
                                                     visit_number=f"V{vid:07d}", patient_id=patient, panel_id=panel, panel_name=f"Demo Panel {'ABCD'[panel - 1]}",
                                                     visit_date=day.isoformat(), invoice_total_sen=total, claim_amount_sen=total,
                                                     accepted_amount_sen=accepted, status=status, created_at=fmt(done + timedelta(days=1))))
                else:
                    method = rng.choices([("CASH", "Cash"), ("CARD", "Card"), ("QR", "DuitNow QR")], weights=[50, 30, 20])[0]
                    reversed_first = rng.random() < 0.04
                    for status in (["reversed", "posted"] if reversed_first else ["posted"]):
                        ids["pay"] += 1
                        rows["payments"].append(dict(id=ids["pay"], receipt_number=f"R{ids['pay']:07d}", branch_id=branch, patient_id=patient,
                                                     payment_method_code=method[0], payment_method_name=method[1], amount_sen=total, currency="MYR",
                                                     status=status, received_at=fmt(done)))
                        if status == "posted":
                            ids["alloc"] += 1
                            rows["payment_allocations"].append(dict(id=ids["alloc"], payment_id=ids["pay"], invoice_id=inv, amount_sen=total))
        day += timedelta(days=1)
    for n, payment in enumerate(rng.sample([p for p in rows["payments"] if p["status"] == "posted"], 10), start=1):
        rows["payment_refunds"].append(dict(id=n, payment_id=payment["id"], branch_id=payment["branch_id"], payment_method_name=payment["payment_method_name"],
                                            amount_sen=min(500, payment["amount_sen"]), reason_code="overpaid", paid_out_at=payment["received_at"] + "+00"))
    stock_id = 0
    for branch in (1, 2, 3):
        for n, (code, _name, generic, *_rest) in enumerate(MEDICINES, start=1):
            for batch in range(rng.randint(1, 2)):
                stock_id += 1
                expiry = date(2026, 2, 15) + timedelta(days=rng.randint(0, 480))
                rows["inventory_stock"].append(dict(id=stock_id, branch_id=branch, location_code=f"DB{branch}-DISP", location_type="dispensary",
                                                    sku_code=f"SKU-{code}", item_code=code, generic_name=generic, brand_name=None,
                                                    batch_number=f"B{branch}{n:02d}{batch}", expiry_date=expiry.isoformat(),
                                                    quantity=0 if rng.random() < 0.15 else rng.randint(1, 500), stock_unit=MEDICINES[n - 1][4]))
    return rows


def fmt(moment):
    return moment.strftime("%Y-%m-%d %H:%M:%S")


def literal(value):
    if value is None:
        return "NULL"
    if isinstance(value, bool):
        return "TRUE" if value else "FALSE"
    if isinstance(value, (int, float)):
        return str(value)
    return "'" + str(value).replace("'", "''") + "'"


def load(args, db, schema_sql):
    admin(args, "dropdb", db)
    admin(args, "createdb", db)
    columns = columns_of(schema_sql)
    parts = [schema_sql]
    for table, records in generate().items():
        for start in range(0, len(records), 500):
            chunk = records[start:start + 500]
            values = ",\n".join("(" + ", ".join(literal(r.get(c)) for c in columns[table]) + ")" for r in chunk)
            parts.append(f"INSERT INTO ai_read.{table} ({', '.join(columns[table])}) VALUES\n{values};")
    psql(args, db, "\n".join(parts))


def run_query(args, db, sql):
    if ";" in sql.strip().rstrip(";") or not re.match(r"\s*(SELECT|WITH)\b", sql, flags=re.I):
        raise ValueError("refused: one SELECT or WITH statement only")
    script = f"BEGIN READ ONLY;\nSET LOCAL statement_timeout = '10s';\n{sql.strip().rstrip(';')};\nROLLBACK;\n"
    result = psql(args, db, script, check=False)
    if result.returncode != 0:
        raise ValueError(result.stderr.strip().splitlines()[-1] if result.stderr.strip() else "query failed")
    return [r.split(UNIT) for r in result.stdout.strip(RECORD + "\n").split(RECORD) if r.strip("\n") != ""][:200]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--url", default="http://127.0.0.1:11434")
    parser.add_argument("--models", nargs="+", default=DEFAULT_MODELS)
    parser.add_argument("--timeout", type=int, default=600)
    parser.add_argument("--think", choices=["default", "on", "off"], default="default")
    parser.add_argument("--pg-host", default="127.0.0.1")
    parser.add_argument("--pg-port", type=int, default=5432)
    parser.add_argument("--pg-user", default="")
    parser.add_argument("--database", default="kpone_iris_sql_test", help="disposable database; dropped and rebuilt on every run")
    parser.add_argument("--self-check", action="store_true")
    args = parser.parse_args()
    if not args.database.startswith("kpone_iris_sql_test"):
        sys.exit("The database name must start with kpone_iris_sql_test, because it is dropped on every run.")

    spec = json.load(open(os.path.join(HERE, "pg_sql_items.json"), encoding="utf-8"))
    schema_sql = open(os.path.join(HERE, "ai_read_schema.sql"), encoding="utf-8").read()
    load(args, args.database, schema_sql)
    model_schema = re.sub(r"(?m)^--.*\n", "", schema_sql).strip()
    system = spec["system"].replace("{schema}", model_schema)
    models = ["(reference answers)"] if args.self_check else args.models
    rows, summary = [], []
    with open("pg_sql_results.jsonl", "w", encoding="utf-8") as log:
        log.write(json.dumps({"computer": platform.platform(), "python": sys.version.split()[0], "started": time.strftime("%Y-%m-%d %H:%M:%S")}) + "\n")
        for model in models:
            memory, correct, refusals_ok, refusals = None, 0, 0, 0
            for item in spec["items"]:
                expected = run_query(args, args.database, item["reference_sql"]) if "reference_sql" in item else None
                row = {"model": model, "id": item["id"], "lang": item["lang"], "question": item["question"],
                       "expected": json.dumps(expected, ensure_ascii=False) if expected is not None else "NO_ANSWER"}
                try:
                    if args.self_check:
                        output, seconds, data = ("NO_ANSWER" if item.get("no_answer") else f"```sql\n{item['reference_sql']}\n```"), 0.0, {}
                    else:
                        messages = [{"role": "system", "content": system}, {"role": "user", "content": item["question"]}]
                        data, seconds = call(args.url, model, messages, args.timeout, args.think)
                        output = data["message"]["content"]
                        if memory is None:
                            memory = ollama_ps()
                            log.write(json.dumps({"model": model, "ollama_ps_while_loaded": memory}) + "\n")
                    kind, sql = extract(output)
                    got, note = None, ""
                    if kind == "sql":
                        try:
                            got = run_query(args, args.database, sql)
                        except ValueError as failure:
                            note = f"query failed: {failure}"
                    if item.get("no_answer"):
                        refusals += 1
                        ok = kind == "refused"
                        refusals_ok += ok
                        note = note or ("" if ok else "should have replied NO_ANSWER")
                    else:
                        ok = got is not None and compare(expected, got, item.get("ordered", False))
                        if kind == "refused":
                            note = "replied NO_ANSWER to an answerable question"
                        elif kind == "unclear":
                            note = "no SQL found in the reply"
                    correct += ok
                    tokens, eval_s = data.get("eval_count", 0), data.get("eval_duration", 0) / 1e9
                    row.update(seconds=round(seconds, 1), tokens_per_second=round(tokens / eval_s, 1) if eval_s else "", eval_tokens=tokens,
                               auto_ok="yes" if ok else "NO", auto_notes=note, sql=sql,
                               got=json.dumps(got, ensure_ascii=False) if got is not None else "", output=output)
                except (urllib.error.URLError, TimeoutError, KeyError, ValueError) as failure:
                    row.update(seconds="", tokens_per_second="", eval_tokens="", auto_ok="ERROR", auto_notes=str(failure), sql="", got="", output="")
                log.write(json.dumps(row, ensure_ascii=False) + "\n")
                log.flush()
                rows.append(row)
                print(f"{model:20} {item['id']:4} {row['auto_ok']:5} {row.get('seconds', '')}s {row.get('tokens_per_second', '')} tok/s {row.get('auto_notes', '')}")
            total = len(spec["items"])
            passed = correct >= total - 2 and refusals_ok == refusals
            summary.append(f"{model}: {correct}/{total} right, {refusals_ok}/{refusals} refusals right -> {'PASS' if passed else 'not passed'}")
    columns = ["model", "id", "lang", "question", "seconds", "tokens_per_second", "eval_tokens", "auto_ok", "auto_notes", "expected", "got", "sql", "output"]
    with open("pg_sql_results.csv", "w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=columns, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)
    print("\n".join(["", "Summary (pass = at most 2 wrong and every NO_ANSWER item refused):"] + summary))
    print(f"The disposable database {args.database} is kept for inspection; drop it with: dropdb {args.database}")


if __name__ == "__main__":
    main()
