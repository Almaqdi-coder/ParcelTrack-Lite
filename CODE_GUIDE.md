# M1 code guide

Read app/src/bootstrap.php before presenting. Functions are grouped in this order:

1. Configuration, generic exception handling, response headers and session cookie settings.
2. db and query create a PDO connection and parameterise statements.
3. csrf and token create and validate unpredictable form tokens.
4. current_user reads the current user from the database, checks active status, session version and inactivity. require_admin rejects users without Admin role.
5. password_error and identity_errors validate input on the server. create_user hashes the password and inserts the account.
6. rate_bucket, limited and record_attempt implement persistent limits.
7. Route allowlist rejects unknown pages. No include path comes from a URL.
8. POST handlers handle login, registration/rider creation, rider disabling, password changes and logout.

In app/public/index.php, the role check in the interface only determines which links appear. The actual permission check occurs in bootstrap.php before rendering or processing the request.

M1 is separate from M3's Admin dashboard: the account landing page here is an account overview. Parcel summary counts remain M3's responsibility.

Know the limitations: attempt checks and updates use separate database operations, so very high concurrency needs a transactional limiter. A registered email is not verified by email in this demo. A password uniqueness reminder cannot detect reuse on other services. No password-reset feature is claimed because the required M1 scope specifies change password. M2 and M3 use these account and session helpers through the shared bootstrap.
