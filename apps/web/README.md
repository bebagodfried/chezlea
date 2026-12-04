# Chez Léa web

Next.js front end for the Chez Léa ERP. It talks to the Laravel API over HTTP and
keeps auth tokens in `httpOnly` cookies.

## Local development

The API must be running on `http://localhost:8000` (see the Docker setup at the
repository root).

```bash
cp .env.example .env.local
pnpm install
pnpm dev
```

The app runs on [http://localhost:3000](http://localhost:3000).

`API_URL` in `.env.local` is the server-side base URL of the API. Browser
requests to `/api/*` are rewritten to `${API_URL}/api/*` by `next.config.ts`, and
Server Actions call the API directly so bearer tokens never reach the client.

## Auth flows

- Password sign-in, with a one-time code step when 2FA is enabled server-side.
- Admin-only user creation, followed by email verification by the new user.
- Forgot password: email code, then a new password.
- Dashboard profile editing, password change, session revocation and sign-out.

Access tokens are refreshed transparently by `proxy.ts` while the refresh token is
still valid. Stale tokens that the API rejects are cleared through the
`/session-expired` route before returning to the sign-in page.
