# Security Policy

## Supported versions

Only the latest commit on the default branch is supported.

## Reporting a vulnerability

Please email andy@greenrobot.com instead of opening a public issue. Include steps to reproduce
and the affected version/commit. You should get a reply within a few days.

## Notes for operators

- Only `/getad/{id}`, `/getadmobile/{id}` and the token-protected `/api` endpoints are public; everything else requires login.
- Ad code entered by admins is served verbatim to visitors by design: treat admin accounts as highly privileged.
- Keep `APP_DEBUG=false` and `APP_KEY` secret (it encrypts stored provider credentials and OAuth tokens).
