export const ACCESS_COOKIE = "chezlea_access";
export const REFRESH_COOKIE = "chezlea_refresh";
export const EMAIL_OTP_COOKIE = "chezlea_email_otp";

/**
 * Auth cookies must be marked Secure only when the web app is served over
 * HTTPS. Docker sets NODE_ENV=production even for plain-HTTP LAN deployments,
 * so the flag is overridable to avoid browsers dropping the session cookies.
 */
export function cookiesUseSecureFlag(): boolean {
  const override = process.env.COOKIE_SECURE;

  if (override !== undefined) {
    return ["1", "true", "yes", "on"].includes(override.trim().toLowerCase());
  }

  return process.env.NODE_ENV === "production";
}
