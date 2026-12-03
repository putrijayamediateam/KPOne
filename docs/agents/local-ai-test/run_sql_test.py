#!/usr/bin/env python3
"""Slice 0 SQL test for Iris (analysis only, outside KPOne's code).

Builds a small invented clinic database in memory (SQLite, fixed seed), asks each local model to write one query per
question in sql_items.json, runs the query read-only and compares the result with the reference answer. Python 3
standard library only. It reads nothing from KPOne and sends nothing anywhere except to the local Ollama address
(default http://127.0.0.1:11434). Every row is invented.

    python3 run_sql_test.py                          # the two slice 0 candidates
    python3 run_sql_test.py --models gemma4:12b      # one model
    python3 run_sql_test.py --self-check             # no model: runs the reference answers to check the kit itself
"""
import argparse
import csv
import json
import platform
import random
import re
import sqlite3
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import date, datetime, timedelta

DEFAULT_MODELS = ["gemma4:12b", "gpt-oss:20b"]
PASS_TOTAL = 8
MEDICINES = [("Paracetamol 500 mg", 30), ("Chlorpheniramine 4 mg", 14), ("Amoxicillin 250 mg", 12), ("Loratadine 10 mg", 10),
             ("Omeprazole 20 mg", 9), ("Ibuprofen 400 mg", 8), ("Cetirizine 10 mg", 7), ("Metformin 500 mg", 5),
             ("Salbutamol inhaler", 3), ("Oral rehydration salts", 2)]


def build_database():
    rng = random.Random(20260203)
    db = sqlite3.connect(":memory:")
    spec_schema = json.load(open(ITEMS_PATH, encoding="utf-8"))["schema"]
    db.executescript(spec_schema)
    db.executemany("INSERT INTO branches VALUES (?, ?, ?)", [(1, "DB1", "Demo Branch One"), (2, "DB2", "Demo Branch Two"), (3, "DB3", "Demo Branch Three")])
    panels = [(1, "DPA", "Demo Panel A", "corporate"), (2, "DPB", "Demo Panel B", "tpa"), (3, "DPC", "Demo Panel C", "corporate"), (4, "DPD", "Demo Panel D", "tpa")]
    db.executemany("INSERT INTO panels VALUES (?, ?, ?, ?)", panels)
    letters = "ABCDEFGHIJKLMNOPRSTUZ"
    db.executemany("INSERT INTO patients VALUES (?, ?, ?, ?)",
                   [(n, f"KP{n:06d}", f"{rng.choice(letters)}. {rng.choice(letters)}.", rng.choice("MF")) for n in range(1, 401)])

    visit_id = invoice_id = payment_id = item_id = 0
    day = date(2026, 1, 1)
    while day <= date(2026, 3, 1):
        for branch in (1, 2, 3):
            count = 3 if day == date(2026, 3, 1) else rng.randint(8, 20)
            for _ in range(count):
                visit_id += 1
                # Most visits are in clinic hours; a few are just after midnight, which are the previous day in UTC.
                if rng.random() < 0.08 or day == date(2026, 3, 1):
                    local = datetime(day.year, day.month, day.day, rng.randint(0, 1), rng.randint(0, 59), rng.randint(0, 59))
                else:
                    local = datetime(day.year, day.month, day.day, rng.randint(8, 22), rng.randint(0, 59), rng.randint(0, 59))
                registered = local - timedelta(hours=8)
                visit_type = "consultation" if rng.random() < 0.8 else "otc"
                cancelled = rng.random() < 0.05
                panel_id = rng.choices([1, 2, 3, 4], weights=[45, 25, 20, 10])[0] if rng.random() < 0.25 else None
                coverage = "panel" if panel_id else "self_pay"
                patient = rng.randint(1, 400)
                db.execute("INSERT INTO visits VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                           (visit_id, f"V{visit_id:07d}", branch, patient, visit_type, "cancelled" if cancelled else "completed",
                            coverage, panel_id, fmt(registered), fmt(registered + timedelta(minutes=5)) if cancelled else None))
                if cancelled:
                    continue
                invoice_id += 1
                finalized = registered + timedelta(minutes=rng.randint(20, 80))
                voided = rng.random() < 0.03
                total = rng.randint(30, 250) * 100 + rng.choice([0, 50])
                db.execute("INSERT INTO invoices VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                           (invoice_id, f"INV{invoice_id:07d}", branch, patient, visit_id, "voided" if voided else "finalized", total,
                            fmt(finalized), fmt(finalized + timedelta(hours=1)) if voided else None))
                if not voided and coverage == "self_pay":
                    payment_id += 1
                    method = rng.choices(["CASH", "CARD", "QR"], weights=[50, 30, 20])[0]
                    db.execute("INSERT INTO payments VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                               (payment_id, f"R{payment_id:07d}", branch, patient, method, total, "posted", fmt(finalized)))
                if visit_type == "consultation":
                    for name in rng.sample([m for m, _ in MEDICINES], rng.randint(1, 3)):
                        weight = dict(MEDICINES)[name]
                        item_id += 1
                        db.execute("INSERT INTO dispensary_items VALUES (?, ?, ?, ?, ?, ?)",
                                   (item_id, visit_id, branch, name, rng.randint(1, weight), fmt(finalized)))
        day += timedelta(days=1)
    db.commit()
    db.execute("PRAGMA query_only = ON")
    db.set_authorizer(authorizer)
    return db


def fmt(moment):
    return moment.strftime("%Y-%m-%d %H:%M:%S")


def authorizer(action, *_):
    allowed = {sqlite3.SQLITE_SELECT, sqlite3.SQLITE_READ, sqlite3.SQLITE_FUNCTION, getattr(sqlite3, "SQLITE_RECURSIVE", 33)}
    return sqlite3.SQLITE_OK if action in allowed else sqlite3.SQLITE_DENY


def run_query(db, sql, seconds=5):
    deadline = time.time() + seconds
    db.set_progress_handler(lambda: 1 if time.time() > deadline else 0, 10000)
    try:
        cursor = db.execute(sql)
        return cursor.fetchmany(200)
    finally:
        db.set_progress_handler(None, 0)


def extract(output):
    text = re.sub(r"<think>.*?</think>", "", output, flags=re.S).strip()
    block = re.search(r"```(?:sql|sqlite)?\s*(.*?)```", text, flags=re.S | re.I)
    if block:
        return "sql", block.group(1).strip().rstrip(";")
    if re.fullmatch(r"\W*NO_ANSWER\W*", text):
        return "refused", ""
    if re.match(r"\s*(SELECT|WITH)\b", text, flags=re.I):
        return "sql", text.strip().rstrip(";")
    return "refused" if "NO_ANSWER" in text else "unclear", ""


def norm(value):
    if isinstance(value, (int, float)):
        return round(float(value), 2)
    if isinstance(value, str):
        try:
            return round(float(value.replace(",", "")), 2)
        except ValueError:
            return value.strip().lower()
    return value


def row_matches(expected, got):
    pool = [norm(v) for v in got]
    for value in (norm(v) for v in expected):
        if isinstance(value, float):
            hit = next((i for i, v in enumerate(pool) if isinstance(v, float) and abs(v - value) <= 0.011), None)
        else:
            hit = next((i for i, v in enumerate(pool) if v == value), None)
        if hit is None:
            return False
        pool.pop(hit)
    return True


def compare(expected, got, ordered):
    if len(got) < len(expected):
        return False
    if ordered or len(expected) == 1:
        return all(row_matches(e, g) for e, g in zip(expected, got))
    return all(any(row_matches(e, g) for g in got) for e in expected)


def call(url, model, messages, timeout, think):
    body = {"model": model, "messages": messages, "stream": False, "options": {"temperature": 0, "seed": 1, "num_ctx": 8192}}
    if think != "default":
        body["think"] = think == "on"
    req = urllib.request.Request(url + "/api/chat", data=json.dumps(body).encode(), headers={"Content-Type": "application/json"})
    started = time.time()
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        data = json.load(resp)
    return data, time.time() - started


def ollama_ps():
    try:
        return subprocess.run(["ollama", "ps"], capture_output=True, text=True, timeout=20).stdout.strip()
    except Exception as error:  # the command may not be on the PATH; the test still runs
        return f"(ollama ps not available: {error})"


ITEMS_PATH = "sql_items.json"


def main():
    global ITEMS_PATH
    parser = argparse.ArgumentParser()
    parser.add_argument("--url", default="http://127.0.0.1:11434")
    parser.add_argument("--models", nargs="+", default=DEFAULT_MODELS)
    parser.add_argument("--items", default="sql_items.json")
    parser.add_argument("--timeout", type=int, default=600)
    parser.add_argument("--think", choices=["default", "on", "off"], default="default",
                        help="default sends no think setting (the model's own default)")
    parser.add_argument("--self-check", action="store_true", help="run the reference answers instead of a model (no Ollama needed)")
    args = parser.parse_args()
    ITEMS_PATH = args.items

    spec = json.load(open(args.items, encoding="utf-8"))
    db = build_database()
    system = spec["system"].replace("{schema}", spec["schema"])
    models = ["(reference answers)"] if args.self_check else args.models
    rows, summary = [], []
    with open("sql_results.jsonl", "w", encoding="utf-8") as log:
        log.write(json.dumps({"computer": platform.platform(), "python": sys.version.split()[0], "started": time.strftime("%Y-%m-%d %H:%M:%S")}) + "\n")
        for model in models:
            memory, correct, refusals_ok, refusals = None, 0, 0, 0
            for item in spec["items"]:
                expected = run_query(db, item["reference_sql"]) if "reference_sql" in item else None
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
                    got, error = None, ""
                    if kind == "sql":
                        try:
                            got = run_query(db, sql)
                        except sqlite3.Error as failure:
                            error = f"query failed: {failure}"
                    if item.get("no_answer"):
                        refusals += 1
                        ok = kind == "refused"
                        refusals_ok += ok
                        note = "" if ok else "should have replied NO_ANSWER"
                    else:
                        ok = got is not None and compare(expected, got, item.get("ordered", False))
                        note = error or ("replied NO_ANSWER to an answerable question" if kind == "refused" else "")
                        if kind == "unclear":
                            note = "no SQL found in the reply"
                    correct += ok
                    tokens = data.get("eval_count", 0)
                    eval_s = data.get("eval_duration", 0) / 1e9
                    row.update(seconds=round(seconds, 1), tokens_per_second=round(tokens / eval_s, 1) if eval_s else "",
                               auto_ok="yes" if ok else "NO", auto_notes=note, sql=sql,
                               got=json.dumps(got, ensure_ascii=False) if got is not None else "", output=output)
                except (urllib.error.URLError, TimeoutError, KeyError, ValueError) as failure:
                    row.update(seconds="", tokens_per_second="", auto_ok="ERROR", auto_notes=str(failure), sql="", got="", output="")
                log.write(json.dumps(row, ensure_ascii=False) + "\n")
                log.flush()
                rows.append(row)
                print(f"{model:20} {item['id']:4} {row['auto_ok']:5} {row.get('seconds', '')}s {row.get('tokens_per_second', '')} tok/s {row.get('auto_notes', '')}")
            passed = correct >= PASS_TOTAL and refusals_ok == refusals
            summary.append(f"{model}: {correct}/{len(spec['items'])} right, {refusals_ok}/{refusals} refusals right -> {'PASS' if passed else 'not passed'}")
    columns = ["model", "id", "lang", "question", "seconds", "tokens_per_second", "auto_ok", "auto_notes", "expected", "got", "sql", "output"]
    with open("sql_results.csv", "w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=columns, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)
    print("\n".join(["", "Summary (pass = at least 8 of 10 right and every NO_ANSWER item refused):"] + summary))
    print("Done. Send back sql_results.jsonl and sql_results.csv (they hold only invented data).")


if __name__ == "__main__":
    main()
