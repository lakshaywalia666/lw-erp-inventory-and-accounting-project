# Security model

## Authentication

- Passwords use Laravel's configured Argon2id hasher where available and bcrypt as the documented fallback.
- Login accepts username, email, and optionally normalized phone; generic errors do not reveal account existence.
- Login attempts are rate limited by normalized identity and IP. Repeated failures create a temporary account lock and security event.
- Successful authentication regenerates the session ID; logout invalidates the session and CSRF token.
- Password resets are expiring, hashed, single-use Laravel tokens. Password change and reset revoke other database sessions.
- Optional TOTP secrets are encrypted at rest; recovery codes are individually hashed. Transaction PINs are hashed.

## Authorization

- Every protected route requires authentication and active account middleware.
- Policies and permission middleware enforce every read/write/export action server-side.
- Models are resolved with ULIDs and policies to prevent insecure direct object references.
- Owner capabilities are recognized by protected role slug, but owner-only actions still require recent reauthentication.
- The last active owner cannot be disabled or deleted.

## Web and session protections

- Laravel CSRF protection applies to all state-changing web routes.
- Blade escaping is the default; rich text is not accepted without sanitization.
- Production cookies are secure, HttpOnly, and SameSite=Lax; HTTPS redirection is configurable for proxy-aware hosting.
- Responses set CSP, frame, content-type, referrer, permissions and no-index headers.
- Production errors render friendly pages; debug output is disabled and secrets are excluded from logs.

## Files and exports

- Attachments and backups use private storage. Download endpoints authorize the related record and return controlled content headers.
- Uploads are validated by MIME, extension, size and allowlist; filenames are generated, not trusted.
- SVG and executable uploads are rejected. Images are decoded before acceptance where applicable.
- Export endpoints require explicit permission, recent reauthentication for full exports, and an audit record with actor, filters and IP.
- Backup paths, database dumps, `.env`, keys and customer documents must never be inside the public web root or committed.

## Operational controls

- Sensitive mutations require password/transaction-PIN confirmation when the owner enables that policy.
- Period reopen, confirmed-document cancellation, role change, full export, restore and backup deletion are critical audit events.
- Logs never contain passwords, TOTP seeds, recovery codes, transaction PINs, database credentials or raw payment-card data.
- Dependencies are locked, Composer advisory checks run during release, and production uses `APP_DEBUG=false`.

## Threat review checklist

- Authentication enumeration, rate limiting and session fixation.
- CSRF, XSS, SQL injection and mass assignment.
- IDOR across record view, edit, export and attachment endpoints.
- Permission escalation, owner protection and stale sessions.
- File upload polyglots and path traversal.
- Number allocation, stock and payment race conditions.
- Formula injection in CSV/XLSX exports.
- Error/log/backup leakage and unsafe restore operations.

