# Switching Iris on at kpjaya.com (step list, 10 Dec 2026)

Iris answers from a free local model (`gpt-oss:20b` in Ollama) on the owner's MacBook. The kpjaya.com server
reaches it over a private Tailscale link, so the model is never on the internet. Patients on kpjaya.com stay
fictional (owner decision, 10 Dec 2026).

Do these steps **after** the database reset and the first Director account. Each step says where it runs.

## A. On the MacBook

1. **Ollama and the model.** If Ollama is not installed yet, download it from ollama.com and open it once. Then, in
   Terminal:

   ```bash
   ollama pull gpt-oss:20b
   ```

2. **Tailscale.** Install the Tailscale app from tailscale.com (or the Mac App Store) and sign in. Use the clinic
   account that will own the private network, the same one the server joins in step B2.

3. **Note the MacBook's Tailscale address** (it starts with `100.`):

   ```bash
   tailscale ip -4
   ```

   Below, `100.x.y.z` means this address.

4. **Let Ollama listen on the Tailscale address only**, not on the Wi-Fi or the internet:

   ```bash
   launchctl setenv OLLAMA_HOST 100.x.y.z:11434
   ```

   Quit Ollama from the menu bar and open it again. If macOS asks whether Ollama may accept incoming connections,
   choose Allow. Repeat this step after every restart of the MacBook (or ask Claude for a small login item that
   does it).

5. **Check it answers:**

   ```bash
   curl http://100.x.y.z:11434/api/tags
   ```

   The answer must list `gpt-oss:20b`.

6. **Keep the MacBook awake during clinic hours.** Keep it on the charger. In System Settings → Battery → Options,
   turn on "Prevent automatic sleeping on power adapter when the display is off". If the MacBook sleeps or is off,
   Iris shows an error; the rest of KPOne keeps working.

## B. On the kpjaya.com server (Forge)

1. **Open a terminal on the server:** Forge → the server → SSH, as the `forge` user.

2. **Install Tailscale and join the same private network.** This is Tailscale's official installer:

   ```bash
   curl -fsSL https://tailscale.com/install.sh | sh
   ```
   ```bash
   sudo tailscale up
   ```

   Open the link it prints and sign in with the same clinic account as in A2.

3. **Check the server can reach the MacBook:**

   ```bash
   curl http://100.x.y.z:11434/api/tags
   ```

   It must list `gpt-oss:20b`. If it times out, check A4 and that both devices show as connected in the Tailscale
   admin page.

4. **Recommended: limit the private network** so the server may reach only Ollama on the MacBook. In the Tailscale
   admin page → Machines, give the server the tag `tag:kpjaya-server` and the MacBook the tag `tag:iris-mac`. Then in
   Access controls, use a rule like:

   ```json
   {
     "tagOwners": { "tag:kpjaya-server": ["autogroup:admin"], "tag:iris-mac": ["autogroup:admin"] },
     "acls": [
       { "action": "accept", "src": ["tag:kpjaya-server"], "dst": ["tag:iris-mac:11434"] },
       { "action": "accept", "src": ["autogroup:admin"], "dst": ["*:*"] }
     ]
   }
   ```

5. **Turn Iris on in the site's environment:** Forge → the site → Environment. Add or change these lines, with the
   real address in place of `100.x.y.z`:

   ```dotenv
   AGENTS_CHAT_ENABLED=true
   AI_CHAT_PROVIDER=ollama
   AI_CHAT_ENDPOINT=http://100.x.y.z:11434/api/chat
   AI_CHAT_MODEL=gpt-oss:20b
   ```

   Save, then on the server, in the site folder:

   ```bash
   php artisan config:cache
   ```

6. **Free SQL for the Director and Finance Officer (optional, recommended).** Iris answers figures from the masked
   `ai_read` views through its own read-only login. Create it once, after the reset, as the database administrator
   (Forge → the server → Database, or `sudo -u postgres psql`). Replace the password with a new strong one. In the
   `GRANT CONNECT` line, replace `kpone` with the site's `DB_DATABASE`; in the last line, replace `kpone` with the
   site's `DB_USERNAME` (both are in Forge → the site → Environment):

   ```sql
   CREATE ROLE kpone_ai_reader LOGIN PASSWORD 'a-new-strong-password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
   ALTER ROLE kpone_ai_reader SET default_transaction_read_only = on;
   ALTER ROLE kpone_ai_reader SET statement_timeout = '10s';
   ALTER ROLE kpone_ai_reader SET search_path = ai_read;
   GRANT CONNECT ON DATABASE kpone TO kpone_ai_reader;
   GRANT USAGE ON SCHEMA ai_read TO kpone_ai_reader;
   GRANT SELECT ON ALL TABLES IN SCHEMA ai_read TO kpone_ai_reader;
   ALTER DEFAULT PRIVILEGES FOR ROLE kpone IN SCHEMA ai_read GRANT SELECT ON TABLES TO kpone_ai_reader;
   ```

   If the role already exists from before the reset, skip `CREATE ROLE` and the three `ALTER ROLE` lines; the grants
   must still be run again, because the reset recreates the `ai_read` views. Then add to the site's environment and
   run `php artisan config:cache` again:

   ```dotenv
   AI_READER_DB_USERNAME=kpone_ai_reader
   AI_READER_DB_PASSWORD=the-same-new-password
   ```

   Keep the password only in Forge's environment. Never paste it into a chat, a file or the code.

## C. Check it works

1. Sign in as the Director. The Iris button is on the left rail, above Settings (on a narrow screen, in the top bar).
2. Ask: "How many visits today?" An answer within about a minute means the link works. A first answer can be slower
   while the model loads.
3. Sign in as a doctor, open a consultation, and check that "Ask Iris" appears in the Note and diagnoses tab.

## D. Day to day

- **The MacBook must be on, awake, connected to Tailscale, with Ollama open,** whenever the clinic wants Iris.
- **To switch Iris off at once:** set `AGENTS_CHAT_ENABLED=false` in Forge → Environment and run
  `php artisan config:cache`. Or the Director switches the chat agent off on the Agents page.
- **Never** forward port 11434 on the router, never set `OLLAMA_HOST` to `0.0.0.0`, and never put an API key in the
  code or in a file.
- Iris never sends patient names, identity numbers or contact details to the model, and answers only within each
  person's own permissions and branches (owner decision, 3 Dec 2026). Real patients still need the go-live checks
  first.
