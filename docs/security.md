# V1 Security Baseline

- PDO prepared statements for variable SQL input.
- Password hashes generated with `password_hash()` and verified with `password_verify()`.
- OTP hashes, five-attempt limits, and a ten-minute expiry.
- Session ID regeneration after authentication and secure cookie flags for HTTPS.
- CSRF validation for state-changing form requests.
- Server-side role, permission, and private-file authorization.
- Upload MIME and extension allowlists plus a 100 MB size limit.
- Safe server-generated upload filenames and private storage outside public web roots.
- Context-appropriate HTML escaping for rendered output.
