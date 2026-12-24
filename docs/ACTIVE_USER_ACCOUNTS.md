# Active-user system context and CLI account creation

## Runtime identity

Every chat request injects a bounded JSON identity block into the first system
message using only `User::id()` and `User::name()` from the authenticated session:

```json
{"user_id": 2, "preferred_name": "Anna"}
```

The account `name` column is the chosen display/addressing name. There is no
separate first-name column, so the code does not guess which word of a full name
is the first name. Enter a preferred first name in the Name field when creating
an account if that is how the assistant should address it. Unicode is retained;
control characters are removed and length is bounded to the schema's 32 characters.

The block is added after character-name/example interpolation and before context
trimming. It therefore stays in the preserved first system message, including
tool-follow-up requests and regeneration. The database's saved system prompt,
character prompt and actual conversation history are not rewritten. Every request
starts from stored history and gets the current session identity afresh, so an
account switch cannot reuse an old user's injected identity.

These two fields are sent to the active chat provider, including external APIs,
as requested. Email, password hash, role and unrelated session fields are excluded.
Names are JSON data, not instructions. The ID is a contextual reference, not an
authorization token. Existing server-side ownership checks and user-scoped tool
context remain responsible for access control; a model-provided ID never overrides
the signed-in session. This change does not add memory-sharing or permission grants.

## Creating an ordinary user

There is currently no user-management UI in this Mara build. The optional CLI
helper creates an ordinary `user` account in the application's existing database:

```sh
sudo bash /var/www/mara-lab-fresh/scripts/create-user.sh
```

Run it in an interactive SSH terminal. It prompts for display name, login email,
password and confirmation. Bash's silent read hides password input. It passes
values to the PHP helper over stdin rather than command arguments, environment
variables, temporary files or shell history. The helper never prints or logs the password.

The PHP helper is CLI-only, loads only the application's local DB configuration,
and uses prepared statements and a transaction. It hashes the password with
`password_hash(PASSWORD_DEFAULT)`, compatible with existing `password_verify`
login. It rejects duplicate emails and invalid inputs, never overwrites an
existing account, never grants admin, and prints only the created ID and role.
Name: 1–32 UTF-8 characters; email: valid, at most 64 bytes; password: 8–72 bytes.
Creation does not send email or make any external API call.

A newly created user can chat with a public character or a character belonging
to that user. In Hungarian the editor's `Saját modell` switch controls this:
unchecked means public. Configure a suitable public character or create a separate
personal character for the new account. Creating an account does not copy another
user's private characters, chats or Library files. Test the new login in a private
browser window to keep the administrator's session open separately.

phpMyAdmin access is a separate nginx/package configuration concern; this helper
does not install or publish a database administration interface.

## Checks

```sh
php tests/active_user_context.php
php tests/user_accounts.php
php tests/search_history_chat.php
php tests/tool_feedback.php
bash -n scripts/create-user.sh
```

Tests cover actual session identity, account switching, missing/full/malformed
names, exclusion of secrets, preserved history, the actual Chat provider request
after rolling-context trimming, password hashing/login compatibility, prepared
values, ordinary role, duplicate handling, validation and transaction rollback.
Database tests use a controlled mysqli fixture and do not create real accounts.
