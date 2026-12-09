const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1').replace(/\/$/, '');

export type ApiErrorBody = {
  error?: { code?: string; message?: string; details?: unknown };
};

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code?: string,
    public readonly details?: unknown,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

// Intentionally memory-only: do not persist bearer tokens in localStorage/sessionStorage.
// A page refresh requires signing in again until an HttpOnly-cookie/BFF flow is implemented.
let accessToken: string | null = null;
let accessTokenExpiresAt: number | null = null;
let activeWorkspaceId: string | null = null;

export function setAccessToken(token: string | null, expiresAt?: string | null): void {
  accessToken = token;
  accessTokenExpiresAt = expiresAt ? Date.parse(expiresAt) : null;
  if (!token) activeWorkspaceId = null;
}

export function getSessionExpiry(): number | null {
  return accessTokenExpiresAt;
}

export function setActiveWorkspace(workspaceId: string | null): void {
  activeWorkspaceId = workspaceId;
}

export function clearClientSession(): void {
  accessToken = null;
  accessTokenExpiresAt = null;
  activeWorkspaceId = null;
}

export async function apiRequest<T>(
  path: string,
  options: { method?: 'GET' | 'POST' | 'DELETE'; body?: unknown; workspace?: boolean; signal?: AbortSignal } = {},
): Promise<T> {
  if (accessToken && (accessTokenExpiresAt === null || !Number.isFinite(accessTokenExpiresAt) || Date.now() >= accessTokenExpiresAt)) {
    clearClientSession();
    throw new ApiError('Your session has expired. Please sign in again.', 401, 'SESSION_EXPIRED');
  }

  const headers: Record<string, string> = { Accept: 'application/json' };
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`;
  if (options.workspace && activeWorkspaceId) headers['X-Workspace-ID'] = activeWorkspaceId;

  const response = await fetch(`${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
    signal: options.signal,
  });

  const body: unknown = response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) {
    const errorBody = body as ApiErrorBody | null;
    if (response.status === 401) clearClientSession();
    throw new ApiError(
      errorBody?.error?.message ?? 'The API request could not be completed.',
      response.status,
      errorBody?.error?.code,
      errorBody?.error?.details,
    );
  }

  return body as T;
}

export type ApiEnvelope<T> = { data: T };
export type UserProfile = { id: string; email: string; display_name: string };
export type Workspace = { workspace_id: string; name: string; base_currency: string; role_key?: string };
export type Business = { id: string; business_code: string; legal_name: string; timezone_name: string; status: string };
export type UploadedWorkspaceFile = { id: string; business_id: string | null; file_name: string; mime_type: string; file_size_bytes: number; sha256: string; created_at: string };
export type WorkspaceFile = UploadedWorkspaceFile & { status: string };
export type BusinessParty = { id: string; code: string; display_name: string; status: string };
export type CsvPreview = {
  file_id: string;
  file_name: string;
  columns: string[];
  rows: Array<{ row_number: number; values: Record<string, string | null>; validation_state: string; errors: string[] }>;
  preview_row_count: number;
  has_more: boolean;
  preview_only: true;
  posting_enabled: false;
};

export async function register(input: { email: string; display_name: string; password: string }): Promise<UserProfile> {
  const result = await apiRequest<ApiEnvelope<{ user: UserProfile }>>('/auth/register', { method: 'POST', body: input });
  return result.data.user;
}

export async function login(input: { email: string; password: string; device_name?: string }): Promise<UserProfile> {
  const result = await apiRequest<ApiEnvelope<{ token: string; expires_at: string; user: UserProfile }>>('/auth/login', { method: 'POST', body: input });
  if (!Number.isFinite(Date.parse(result.data.expires_at))) {
    throw new ApiError('The API returned an invalid session expiry.', 0, 'INVALID_RESPONSE');
  }
  setAccessToken(result.data.token, result.data.expires_at);
  return result.data.user;
}

export async function logout(): Promise<void> {
  try {
    await apiRequest('/auth/logout', { method: 'POST' });
  } finally {
    clearClientSession();
  }
}

export async function getCurrentUser(): Promise<UserProfile> {
  const result = await apiRequest<ApiEnvelope<UserProfile>>('/me');
  return result.data;
}

export async function getWorkspaces(): Promise<Workspace[]> {
  const result = await apiRequest<ApiEnvelope<Workspace[]>>('/workspaces');
  return result.data;
}

export async function createWorkspace(input: { name: string; base_currency: string }): Promise<Workspace> {
  const result = await apiRequest<ApiEnvelope<Workspace>>('/workspaces', { method: 'POST', body: input });
  return result.data;
}

export async function getSessions(): Promise<Array<{ id: string; device_name: string; created_at: string; last_used_at: string; expires_at: string }>> {
  const result = await apiRequest<ApiEnvelope<Array<{ id: string; device_name: string; created_at: string; last_used_at: string; expires_at: string }>>>('/auth/sessions');
  return result.data;
}

export async function revokeSession(sessionId: string): Promise<boolean> {
  const result = await apiRequest<ApiEnvelope<{ revoked: boolean }>>(
    `/auth/sessions/${encodeURIComponent(sessionId)}`,
    { method: 'DELETE' },
  );
  return result.data.revoked;
}

export async function getWorkspaceBusinesses(): Promise<Business[]> {
  const result = await apiRequest<ApiEnvelope<Business[]>>('/workspace/businesses', { workspace: true });
  return result.data;
}

export async function createBusiness(input: { business_code: string; legal_name: string; timezone_name: string }): Promise<Business> {
  const result = await apiRequest<ApiEnvelope<Business>>('/workspace/businesses', {
    method: 'POST',
    body: input,
    workspace: true,
  });
  return result.data;
}

export async function uploadWorkspaceFile(file: File, businessId?: string): Promise<UploadedWorkspaceFile> {
  if (accessToken && (accessTokenExpiresAt === null || !Number.isFinite(accessTokenExpiresAt) || Date.now() >= accessTokenExpiresAt)) {
    clearClientSession();
    throw new ApiError('Your session has expired. Please sign in again.', 401, 'SESSION_EXPIRED');
  }
  if (!activeWorkspaceId) {
    throw new ApiError('Select a business workspace before uploading.', 400, 'WORKSPACE_REQUIRED');
  }

  const form = new FormData();
  form.append('file', file);
  if (businessId) form.append('business_id', businessId);
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Workspace-ID': activeWorkspaceId };
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`;

  const response = await fetch(`${API_BASE_URL}/workspace/files`, { method: 'POST', headers, body: form });
  const body: unknown = await response.json().catch(() => null);
  if (response.status === 401) clearClientSession();
  if (!response.ok) {
    const errorBody = body as ApiErrorBody | null;
    throw new ApiError(
      errorBody?.error?.message ?? 'The file could not be uploaded.',
      response.status,
      errorBody?.error?.code,
      errorBody?.error?.details,
    );
  }
  return (body as ApiEnvelope<UploadedWorkspaceFile>).data;
}

export async function getWorkspaceFiles(): Promise<WorkspaceFile[]> {
  const result = await apiRequest<ApiEnvelope<WorkspaceFile[]>>('/workspace/files', { workspace: true });
  return result.data;
}

export async function getSuppliers(businessId: string): Promise<BusinessParty[]> {
  const result = await apiRequest<ApiEnvelope<BusinessParty[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/suppliers`,
    { workspace: true },
  );
  return result.data;
}

export async function createSupplier(businessId: string, input: { code: string; display_name: string }): Promise<BusinessParty> {
  const result = await apiRequest<ApiEnvelope<BusinessParty>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/suppliers`,
    { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}

export async function getCustomers(businessId: string): Promise<BusinessParty[]> {
  const result = await apiRequest<ApiEnvelope<BusinessParty[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/customers`,
    { workspace: true },
  );
  return result.data;
}

export async function createCustomer(businessId: string, input: { code: string; display_name: string }): Promise<BusinessParty> {
  const result = await apiRequest<ApiEnvelope<BusinessParty>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/customers`,
    { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}

export async function previewWorkspaceCsv(fileId: string): Promise<CsvPreview> {
  const result = await apiRequest<ApiEnvelope<CsvPreview>>(
    `/workspace/files/${encodeURIComponent(fileId)}/csv-preview`,
    { workspace: true },
  );
  return result.data;
}

export async function getWorkspaceFeature(featureKey: string): Promise<{ feature_key: string; enabled: boolean }> {
  const result = await apiRequest<ApiEnvelope<{ feature_key: string; enabled: boolean }>>(
    `/workspace/features/${encodeURIComponent(featureKey)}`,
    { workspace: true },
  );
  return result.data;
}
