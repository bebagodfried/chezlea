export type FieldErrors = Record<string, string[]>;

export type ApiResult<T> = {
  ok: boolean;
  status: number;
  data: T | null;
  message: string | null;
  errors?: FieldErrors;
};

export type AuthUser = {
  id: number;
  username: string;
  firstname: string;
  lastname: string;
  email: string;
};

export type AuthTokens = {
  access_token: string;
  refresh_token: string;
  token_type: string;
  expires_in: number;
  user: AuthUser;
};

export type OtpChallenge = {
  success: false;
  otpToken: string;
  message: string;
};

export type User = AuthUser & {
  email_verified_at: string | null;
  active: boolean;
  two_fa_enabled: boolean;
  roles: string[];
  permissions: string[];
};

export type Session = {
  id: number;
  name: string;
  abilities: string[];
  last_used_at: string | null;
  expires_at: string | null;
  created_at: string | null;
};

export type Role = {
  id: number;
  name: string;
  guard_name: string;
  permissions: string[];
};

export type ApiInfo = {
  name: string;
  version: number;
  description: string;
  author: string;
  maintainer: string;
  support: string;
  license: string;
  license_url: string;
  environment: string;
  timestamp: string;
};

export type ActionState = {
  ok?: boolean;
  message?: string;
  errors?: FieldErrors;
  otpToken?: string;
  resetToken?: string;
  step?: "email" | "otp" | "reset";
};
