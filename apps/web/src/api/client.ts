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
  options: { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: unknown; workspace?: boolean; signal?: AbortSignal } = {},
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
export type Unit = { id: string; unit_code: string; display_name: string; dimension_key: string };
export type Product = { id: string; sku: string | null; name: string; normalized_name: string; status: string; base_unit_id: string; base_unit_code?: string };
export type SupplierPrice = { id: string; pack_size?: string; supplier_id: string; supplier_code: string; supplier_name: string; unit_id: string; unit_code: string; quoted_price: string; quantity: string; discount_per_unit: string; currency: string; tax_inclusive: boolean; observed_at: string; source_file_id: string | null; source_row_number: number | null; source_file_name: string | null; normalized_unit_price: string | number | null; normalization_state: string };
export type SupplierPriceHistory = { product_id: string; prices: SupplierPrice[]; summary: { observation_count: number; normalized_count: number; unit_conversion_required_count: number; latest_comparable_supplier_count: number; supplier_trends: Array<{ supplier_id: string; supplier_name: string; tax_basis: string; previous_price: string | number; previous_observed_at: string; latest_price: string | number; latest_observed_at: string; change_percent: number; direction: string }>; outlier_flags: Array<{ supplier_id: string; supplier_name: string; tax_basis: string; normalized_unit_price: string | number; median_price: number; method: string }>; outlier_method: string; outlier_groups_evaluated: number; outlier_status: string; lowest_by_tax_basis: Array<{ supplier_id: string; supplier_name: string; normalized_unit_price: string | number; currency: string; tax_basis: string; observed_at: string }>; currency_basis: string | null; fx_conversion_applied: false; tax_inclusive_and_exclusive_compared_separately: true } };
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


export async function getWorkspaceUnits(): Promise<Unit[]> {
  const result = await apiRequest<ApiEnvelope<Unit[]>>('/workspace/units', { workspace: true });
  return result.data;
}

export async function createWorkspaceUnit(input: { unit_code: string; display_name: string; dimension_key: string }): Promise<Unit> {
  const result = await apiRequest<ApiEnvelope<Unit>>('/workspace/units', { method: 'POST', body: input, workspace: true });
  return result.data;
}

export async function getBusinessProducts(businessId: string): Promise<Product[]> {
  const result = await apiRequest<ApiEnvelope<Product[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products`,
    { workspace: true },
  );
  return result.data;
}

export async function createBusinessProduct(businessId: string, input: { sku?: string; name: string; base_unit_id: string }): Promise<Product> {
  const result = await apiRequest<ApiEnvelope<Product>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products`,
    { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}

export async function createProductAlias(businessId: string, productId: string, alias: string): Promise<{ id: string; product_id: string; alias: string; normalized_alias: string }> {
  const result = await apiRequest<ApiEnvelope<{ id: string; product_id: string; alias: string; normalized_alias: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products/${encodeURIComponent(productId)}/aliases`,
    { method: 'POST', body: { alias }, workspace: true },
  );
  return result.data;
}

export async function createProductUnitConversion(businessId: string, productId: string, input: { from_unit_id: string; to_unit_id: string; conversion_factor: string }): Promise<{ id: string; status: string }> {
  const result = await apiRequest<ApiEnvelope<{ id: string; status: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products/${encodeURIComponent(productId)}/unit-conversions`,
    { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}

export async function getSupplierPriceHistory(businessId: string, productId: string): Promise<SupplierPriceHistory> {
  const result = await apiRequest<ApiEnvelope<SupplierPriceHistory>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products/${encodeURIComponent(productId)}/supplier-prices`,
    { workspace: true },
  );
  return result.data;
}

export async function createSupplierPriceObservation(
  businessId: string,
  productId: string,
  input: { supplier_id: string; unit_id: string; quoted_price: string; quantity?: string; discount_per_unit?: string; pack_size?: string; currency: string; tax_inclusive: boolean; observed_at: string; source_file_id?: string; source_row_number?: number },
): Promise<{ id: string; status: string }> {
  const result = await apiRequest<ApiEnvelope<{ id: string; status: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products/${encodeURIComponent(productId)}/supplier-prices`,
    { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}


export type SupplierPriceDashboard = {
  observations: Array<{ id: string; product_id: string; product_name: string; sku: string | null; supplier_id: string; supplier_name: string; currency: string; tax_basis: string; quoted_price: string; discount_per_unit: string; pack_size: string; unit_code: string; normalized_unit_price: number | null; observed_at: string }>;
  latest_comparisons: Array<{ product_id: string; product_name: string; supplier_id: string; supplier_name: string; tax_basis: string; normalized_unit_price: number; currency: string; observed_at: string }>;
  historical_trends: Array<{ product_id: string; product_name: string; supplier_id: string; supplier_name: string; tax_basis: string; previous_price: number; latest_price: number; change_percent: number; direction: string; previous_observed_at: string; latest_observed_at: string }>;
  alerts: Array<{ review_key: string; type: string; severity: string; product_id: string; product_name: string; supplier_id: string; supplier_name: string; tax_basis: string; change_percent: number; review: { status: string; action: string; notes: string | null; assigned_to_user_id: string | null } | null }>;
  summary: { observation_count: number; normalized_count: number; tax_basis_separated: boolean; fx_conversion_applied: false; increase_alert_threshold_percent: number };
};

export async function getSupplierPriceDashboard(businessId: string): Promise<SupplierPriceDashboard> {
  const result = await apiRequest<ApiEnvelope<SupplierPriceDashboard>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/supplier-price-intelligence`,
    { workspace: true },
  );
  return result.data;
}

export async function actOnSupplierPriceReview(businessId: string, input: {
  review_key: string; product_id: string; supplier_id?: string;
  action: 'ACKNOWLEDGE' | 'ASSIGN' | 'DISMISS' | 'RESOLVE';
  assigned_to_user_id?: string; notes?: string;
}): Promise<{ review_key: string; status: string; action: string }> {
  const result = await apiRequest<ApiEnvelope<{ review_key: string; status: string; action: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/supplier-price-reviews/actions`,
    { method: 'POST', body: input, workspace: true },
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


export type DocumentLineItem = { description: string; quantity: string; unit?: string; rate: string; tax_amount?: string; line_total: string };
export type BusinessDocument = {
  id: string; source_file_id: string; document_type: string; source_format: string; status: string;
  supplier_name: string | null; invoice_number: string | null; invoice_date: string | null;
  currency: string | null; subtotal: string | null; discount_total: string; tax_total: string | null;
  grand_total: string | null; line_items: DocumentLineItem[]; extraction_payload: Record<string, unknown>;
  validation_errors: Array<{ code: string; line?: number; duplicate_document_id?: string }>;
  duplicate_of_id: string | null; review_version: number; created_at: string;
};
export type DocumentQueueItem = Pick<BusinessDocument,
  'id' | 'source_file_id' | 'document_type' | 'source_format' | 'status' | 'supplier_name' |
  'invoice_number' | 'invoice_date' | 'currency' | 'grand_total' | 'duplicate_of_id' | 'review_version' | 'created_at'
>;
export async function startBusinessDocumentIntake(businessId: string, fileId: string) {
  const result = await apiRequest<ApiEnvelope<{ id: string; status: string; source_format?: string; extraction_state?: string; automatic_posting?: false; duplicate?: boolean; duplicate_document_id?: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(fileId)}/intake`,
    { method: 'POST', workspace: true },
  );
  return result.data;
}
export async function getBusinessDocuments(businessId: string): Promise<DocumentQueueItem[]> {
  const result = await apiRequest<ApiEnvelope<DocumentQueueItem[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents`, { workspace: true },
  );
  return result.data;
}
export async function getBusinessDocument(businessId: string, documentId: string): Promise<BusinessDocument> {
  const result = await apiRequest<ApiEnvelope<BusinessDocument>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}`, { workspace: true },
  );
  return result.data;
}
export async function saveBusinessDocumentReview(businessId: string, documentId: string, input: {
  document_type: string; supplier_name?: string; invoice_number?: string; invoice_date?: string;
  currency?: string; subtotal?: string; discount_total?: string; tax_total?: string; grand_total?: string;
  line_items: DocumentLineItem[];
}) {
  const result = await apiRequest<ApiEnvelope<{ id: string; status: string; validation_errors: BusinessDocument['validation_errors']; review_version: number; approval_allowed: boolean }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/review`,
    { method: 'PUT', body: input, workspace: true },
  );
  return result.data;
}
export async function approveBusinessDocument(businessId: string, documentId: string) {
  const result = await apiRequest<ApiEnvelope<{ record_id: string; already_recorded: boolean }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/approve`,
    { method: 'POST', workspace: true },
  );
  return result.data;
}
export async function rejectBusinessDocument(businessId: string, documentId: string, reason: string) {
  const result = await apiRequest<ApiEnvelope<{ id: string; status: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/reject`,
    { method: 'POST', body: { reason }, workspace: true },
  );
  return result.data;
}


export type DocumentHistoryEvent = { id: string; actor_user_id: string | null; event_type: string; metadata: Record<string, unknown>; created_at: string };
export async function getBusinessDocumentHistory(businessId: string, documentId: string): Promise<DocumentHistoryEvent[]> {
  const result = await apiRequest<ApiEnvelope<DocumentHistoryEvent[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/history`,
    { workspace: true },
  );
  return result.data;
}
export type DocumentRevision = {
  id: string; revision_number: number; event_type: string;
  snapshot: Record<string, unknown>; actor_user_id: string | null; created_at: string;
};
export async function getBusinessDocumentRevisions(businessId: string, documentId: string): Promise<DocumentRevision[]> {
  const result = await apiRequest<ApiEnvelope<DocumentRevision[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/revisions`,
    { workspace: true },
  );
  return result.data;
}

export async function extractBusinessDocument(businessId: string, documentId: string) {
  const result = await apiRequest<ApiEnvelope<{
    id: string; status: string; extraction_state: string; field_confidence: Record<string, number>;
    source_references: Record<string, unknown>; validation_errors: BusinessDocument['validation_errors'];
    automatic_posting: false;
  }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/documents/${encodeURIComponent(documentId)}/extract`,
    { method: 'POST', workspace: true },
  );
  return result.data;
}


export async function getWorkspaceFilePreview(fileId: string): Promise<Blob> {
  if (accessToken && (accessTokenExpiresAt === null || !Number.isFinite(accessTokenExpiresAt) || Date.now() >= accessTokenExpiresAt)) {
    clearClientSession();
    throw new ApiError('Your session has expired. Please sign in again.', 401, 'SESSION_EXPIRED');
  }
  if (!activeWorkspaceId) throw new ApiError('Select a workspace before previewing a file.', 400, 'WORKSPACE_REQUIRED');
  const headers: Record<string, string> = { Accept: 'application/pdf, image/jpeg, image/png, image/webp', 'X-Workspace-ID': activeWorkspaceId };
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`;
  const response = await fetch(`${API_BASE_URL}/workspace/files/${encodeURIComponent(fileId)}/preview`, { headers });
  if (response.status === 401) clearClientSession();
  if (!response.ok) {
    const body = await response.json().catch(() => null) as ApiErrorBody | null;
    throw new ApiError(body?.error?.message ?? 'The source document preview is unavailable.', response.status, body?.error?.code);
  }
  return response.blob();
}


export type ProductProfitabilityRow = {
  product_id: string; product_name: string; sku: string | null; currency: string;
  category_id: string | null; category_name: string; contribution_share_percent: string | null;
  sources: Array<{ fulfilment_id: string; transaction_id: string; transaction_line_id: string; fulfilled_date: string }>;
  gross_sales: string; discounts: string; returned_sales: string; net_sales: string;
  cogs: string | null; gross_profit: string | null; gross_margin_percent: string | null;
  cost_coverage_percent: string; data_status: 'AVAILABLE' | 'PARTIAL' | 'NOT_ENOUGH_DATA'; fulfilment_count: number;
};
export type ProductProfitabilityReport = {
  period: { from: string; to: string }; currency: string | null; calculated_at: string;
  eligible_quantity: string; costed_quantity: string;
  readiness: 'AVAILABLE' | 'PARTIAL' | 'NOT_ENOUGH_DATA'; cost_coverage_percent: string;
  net_sales: string; gross_profit: string | null; coverage_threshold_percent: string;
  products: ProductProfitabilityRow[];
  categories: Array<{ category_id: string | null; category_name: string; net_sales: string; cogs: string | null; gross_profit: string | null; product_count: number }>;
  trends: Array<{ period: string; net_sales: string; cogs: string | null; gross_profit: string | null; cost_coverage_percent: string }>;
};
export type ProductCategory = { id: string; name: string };
export async function getProductCategories(businessId: string): Promise<ProductCategory[]> {
  const result = await apiRequest<ApiEnvelope<ProductCategory[]>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/product-categories`, { workspace: true },
  );
  return result.data;
}
export async function createProductCategory(businessId: string, name: string): Promise<ProductCategory> {
  const result = await apiRequest<ApiEnvelope<ProductCategory>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/product-categories`,
    { method: 'POST', body: { name }, workspace: true },
  );
  return result.data;
}
export async function assignProductCategory(businessId: string, productId: string, categoryId: string | null): Promise<void> {
  await apiRequest<ApiEnvelope<{ product_id: string; category_id: string | null }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/products/${encodeURIComponent(productId)}/category`,
    { method: 'PUT', body: { category_id: categoryId }, workspace: true },
  );
}

export async function getProductProfitability(businessId: string, from: string, to: string): Promise<ProductProfitabilityReport> {
  const query = new URLSearchParams({ from, to });
  const result = await apiRequest<ApiEnvelope<ProductProfitabilityReport>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/product-profitability?${query.toString()}`,
    { workspace: true },
  );
  return result.data;
}

export type ExpenseRecord = {
  id: string; vendor_name: string | null; category: string; description: string | null;
  expense_date: string; amount: string; currency: string; reference: string | null; status: string;
};
export type ExpenseAlert = {
  id: string; type: 'DUPLICATE_CANDIDATE' | 'SPEND_SPIKE' | 'RECURRING_CHANGE';
  severity: 'LOW' | 'MEDIUM' | 'HIGH'; title: string; message: string;
  evidence: Record<string, unknown>; workflow_status: string; owner_note: string | null;
};
export type ExpenseDashboard = {
  period: { from: string; to: string };
  summary: { expense_total: string | null; currency: string | null; totals_by_currency: Record<string, string>; expense_count: number; open_alerts: number; duplicate_candidates: number; spend_spikes: number; recurring_changes: number };
  alerts: ExpenseAlert[]; readiness: string;
};
export async function getExpenses(businessId: string): Promise<{ expenses: ExpenseRecord[]; count: number; total: string | null; totals_by_currency: Record<string, string>; categories: string[]; currency: string | null; readiness: string }> {
  const result = await apiRequest<ApiEnvelope<{ expenses: ExpenseRecord[]; count: number; total: string | null; totals_by_currency: Record<string, string>; categories: string[]; currency: string | null; readiness: string }>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/expenses`, { workspace: true },
  );
  return result.data;
}
export async function createExpense(businessId: string, input: {
  vendor_name?: string; category: string; description?: string; expense_date: string;
  amount: string; currency: string; reference?: string;
}): Promise<ExpenseRecord> {
  const result = await apiRequest<ApiEnvelope<ExpenseRecord>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/expenses`, { method: 'POST', body: input, workspace: true },
  );
  return result.data;
}
export async function getExpenseDashboard(businessId: string): Promise<ExpenseDashboard> {
  const result = await apiRequest<ApiEnvelope<ExpenseDashboard>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/expense-leak-dashboard`, { workspace: true },
  );
  return result.data;
}
export async function importExpenseCsv(businessId: string, file: File): Promise<{ imported_count: number; expense_ids: string[] }> {
  if (accessToken && (accessTokenExpiresAt === null || !Number.isFinite(accessTokenExpiresAt) || Date.now() >= accessTokenExpiresAt)) {
    clearClientSession();
    throw new ApiError('Your session has expired. Please sign in again.', 401, 'SESSION_EXPIRED');
  }
  const form = new FormData();
  form.append('file', file);
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`;
  if (activeWorkspaceId) headers['X-Workspace-ID'] = activeWorkspaceId;
  const response = await fetch(`${API_BASE_URL}/workspace/businesses/${encodeURIComponent(businessId)}/expenses/import`, {
    method: 'POST', headers, body: form,
  });
  const body = await response.json().catch(() => null) as ApiEnvelope<{ imported_count: number; expense_ids: string[] }> | ApiErrorBody | null;
  if (!response.ok) {
    const errorBody = body as ApiErrorBody | null;
    if (response.status === 401) clearClientSession();
    throw new ApiError(errorBody?.error?.message ?? 'CSV import failed.', response.status, errorBody?.error?.code, errorBody?.error?.details);
  }
  return (body as ApiEnvelope<{ imported_count: number; expense_ids: string[] }>).data;
}
export async function correctExpense(businessId: string, expenseId: string, input: Pick<ExpenseRecord, 'category'>): Promise<ExpenseRecord> {
  const result = await apiRequest<ApiEnvelope<ExpenseRecord>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/expenses/${encodeURIComponent(expenseId)}`,
    { method: 'PUT', body: input, workspace: true },
  );
  return result.data;
}
export async function updateExpenseAlert(businessId: string, alertId: string, action: 'ACKNOWLEDGED' | 'DISMISSED' | 'CONFIRMED_DUPLICATE', owner_note?: string): Promise<void> {
  await apiRequest(
    `/workspace/businesses/${encodeURIComponent(businessId)}/expense-alerts/${encodeURIComponent(alertId)}/actions`,
    { method: 'POST', body: { action, owner_note }, workspace: true },
  );
}


export type ComplaintCase = {
  id:string; source_type:string; occurred_at:string; channel:string; original_text:string|null;
  customer_reference:string|null; product_reference:string|null; issue_category:string; severity:string;
  status:string; classification_label:string|null; classification_confidence:string|null;
  review_required:boolean; resolution_summary:string|null; created_at:string;
};
export type ComplaintDashboard = {
  period:{from:string;to:string}; total_cases:number; open_cases:number; resolved_cases:number;
  review_required:number; median_resolution_seconds:number|null; resolution_sample_count:number;
  resolution_denominator:number; unresolved_ageing_count:number;
  themes:Array<{category:string;count:number;case_ids:string[]}>; theme_minimum_cases:number;
};
export async function getComplaints(businessId:string):Promise<{cases:ComplaintCase[];count:number;categories:string[];channels:string[];statuses:string[]}> {
  const r=await apiRequest<ApiEnvelope<{cases:ComplaintCase[];count:number;categories:string[];channels:string[];statuses:string[]}>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/complaints`,{workspace:true});
  return r.data;
}
export async function createComplaint(businessId:string,input:{occurred_at:string;channel:string;original_text:string;customer_reference?:string;product_reference?:string;severity?:string}):Promise<ComplaintCase>{
  const r=await apiRequest<ApiEnvelope<ComplaintCase>>(`/workspace/businesses/${encodeURIComponent(businessId)}/complaints`,{method:'POST',body:input,workspace:true});return r.data;
}
export async function getComplaintDashboard(businessId:string):Promise<ComplaintDashboard>{
  const r=await apiRequest<ApiEnvelope<ComplaintDashboard>>(`/workspace/businesses/${encodeURIComponent(businessId)}/complaint-dashboard`,{workspace:true});return r.data;
}
export async function importComplaintCsv(businessId:string,file:File):Promise<{imported_count:number;case_ids:string[]}>{
  if(accessToken&&(accessTokenExpiresAt===null||!Number.isFinite(accessTokenExpiresAt)||Date.now()>=accessTokenExpiresAt)){clearClientSession();throw new ApiError('Your session has expired. Please sign in again.',401,'SESSION_EXPIRED');}
  const form=new FormData();form.append('file',file);const headers:Record<string,string>={Accept:'application/json'};
  if(accessToken)headers.Authorization=`Bearer ${accessToken}`;if(activeWorkspaceId)headers['X-Workspace-ID']=activeWorkspaceId;
  const response=await fetch(`${API_BASE_URL}/workspace/businesses/${encodeURIComponent(businessId)}/complaints/import`,{method:'POST',headers,body:form});
  const body=await response.json().catch(()=>null) as ApiEnvelope<{imported_count:number;case_ids:string[]}>|ApiErrorBody|null;
  if(!response.ok){if(response.status===401)clearClientSession();const e=body as ApiErrorBody|null;throw new ApiError(e?.error?.message??'Complaint CSV import failed.',response.status,e?.error?.code,e?.error?.details);}
  return (body as ApiEnvelope<{imported_count:number;case_ids:string[]}>).data;
}
export async function getComplaintDetail(businessId:string,caseId:string):Promise<{case:ComplaintCase;events:Array<Record<string,unknown>>}>{
 const r=await apiRequest<ApiEnvelope<{case:ComplaintCase;events:Array<Record<string,unknown>>}>>(`/workspace/businesses/${encodeURIComponent(businessId)}/complaints/${encodeURIComponent(caseId)}`,{workspace:true});return r.data;
}
export async function updateComplaint(businessId:string,caseId:string,input:{issue_category?:string;severity?:string;owner_notes?:string}):Promise<ComplaintCase>{
 const r=await apiRequest<ApiEnvelope<ComplaintCase>>(`/workspace/businesses/${encodeURIComponent(businessId)}/complaints/${encodeURIComponent(caseId)}`,{method:'PUT',body:input,workspace:true});return r.data;
}
export async function actOnComplaint(businessId:string,caseId:string,action:string,reason?:string,resolution_summary?:string):Promise<void>{
 await apiRequest(`/workspace/businesses/${encodeURIComponent(businessId)}/complaints/${encodeURIComponent(caseId)}/actions`,{method:'POST',body:{action,reason,resolution_summary},workspace:true});
}


export type PurchasingCsvResult={mode:string;rows_seen:number;valid_rows:number;imported_rows:number;errors:Array<{row:number;errors:string[]}>};
export async function importPurchasingCsv(businessId:string,file:File,dryRun=true):Promise<PurchasingCsvResult>{
 if(accessToken&&(accessTokenExpiresAt===null||!Number.isFinite(accessTokenExpiresAt)||Date.now()>=accessTokenExpiresAt)){clearClientSession();throw new ApiError('Your session has expired. Please sign in again.',401,'SESSION_EXPIRED');}
 const form=new FormData();form.append('file',file);form.append('dry_run',dryRun?'1':'0');
 const headers:Record<string,string>={Accept:'application/json'};if(accessToken)headers.Authorization=`Bearer ${accessToken}`;if(activeWorkspaceId)headers['X-Workspace-ID']=activeWorkspaceId;
 const response=await fetch(`${API_BASE_URL}/workspace/businesses/${encodeURIComponent(businessId)}/purchasing/import`,{method:'POST',headers,body:form});
 const body=await response.json().catch(()=>null) as ApiEnvelope<PurchasingCsvResult>|ApiErrorBody|null;
 if(!response.ok){if(response.status===401)clearClientSession();const e=body as ApiErrorBody|null;throw new ApiError(e?.error?.message??'Purchasing CSV import failed.',response.status,e?.error?.code,e?.error?.details);}
 return (body as ApiEnvelope<PurchasingCsvResult>).data;
}

export type DecisionEvidenceSource = {
  source: string;
  key: string;
  label: string;
  status: 'LOCKED' | 'NEEDS_SETUP' | 'AVAILABLE' | 'NOT_ENOUGH_DATA' | 'UNVERIFIED' | 'STALE' | string;
  record_count: number | null;
  period: { from: string; to: string };
  evidence: Array<{ type: string; source: string; record_count: number; date_range: { from: string; to: string }; reference: string }>;
};
export type DecisionAssistantContext = {
  assistant: string;
  mode: string;
  provider_generation: string;
  readiness: string;
  period: { from: string; to: string };
  available_source_count: number;
  sources: DecisionEvidenceSource[];
  recommendations: Array<Record<string, unknown>>;
  limitations: string[];
};
export async function getDecisionAssistantContext(businessId: string, from: string, to: string): Promise<DecisionAssistantContext> {
  const query = new URLSearchParams({ from, to });
  const result = await apiRequest<ApiEnvelope<DecisionAssistantContext>>(
    `/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/context?${query.toString()}`,
    { workspace: true },
  );
  return result.data;
}

export type F10Answer = {
  status: 'ANSWERED' | 'ABSTAINED';
  confidence: number;
  answer: string;
  facts: Array<Record<string, unknown>>;
  calculations: Array<{ name: string; formula: string; version: string }>;
  citations: Array<{ source: string; table: string; reference: string; business_id: string; period: { from: string; to: string }; freshness: string }>;
  confidence_reason: string;
  limitations: string[];
  suggested_actions: Array<{ action_key: string; description: string }>;
};
export type F10AskResult = {
  conversation_id: string;
  message_id: string;
  answer: F10Answer;
  proposals: Array<{ id: string; action_key: string; description: string; status: string }>;
  usage: { used: number; limit: number; tier: string };
};
export async function askDecisionAssistant(businessId: string, input: { question: string; from: string; to: string; conversation_id?: string }): Promise<F10AskResult> {
  const r = await apiRequest<ApiEnvelope<F10AskResult>>(`/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/ask`, { method: 'POST', workspace: true, body: input });
  return r.data;
}
export async function getDecisionConversations(businessId: string): Promise<Array<{ id: string; title: string; updated_at: string }>> {
  const r = await apiRequest<ApiEnvelope<Array<{ id: string; title: string; updated_at: string }>>>(`/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/conversations`, { workspace: true });
  return r.data;
}
export async function getDecisionConversation(businessId: string, conversationId: string): Promise<{ conversation: Record<string, unknown>; messages: Array<Record<string, unknown>> }> {
  const r = await apiRequest<ApiEnvelope<{ conversation: Record<string, unknown>; messages: Array<Record<string, unknown>> }>>(`/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/conversations/${encodeURIComponent(conversationId)}`, { workspace: true });
  return r.data;
}
export async function sendDecisionFeedback(businessId: string, messageId: string, input: { rating: 'HELPFUL' | 'NOT_HELPFUL' | 'REPORT_ISSUE'; reason_code?: string; comment?: string }): Promise<void> {
  await apiRequest(`/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/messages/${encodeURIComponent(messageId)}/feedback`, { method: 'POST', workspace: true, body: input });
}
export async function decideDecisionProposal(businessId: string, proposalId: string, decision: 'CONFIRMED' | 'DISMISSED', owner_note?: string): Promise<{ proposal_id: string; status: string; executed: false }> {
  const r = await apiRequest<ApiEnvelope<{ proposal_id: string; status: string; executed: false }>>(`/workspace/businesses/${encodeURIComponent(businessId)}/decision-assistant/proposals/${encodeURIComponent(proposalId)}/decision`, { method: 'POST', workspace: true, body: { decision, owner_note } });
  return r.data;
}


export type F1WorkspaceMember = { user_id: string; display_name: string; role_key: string; status: string };
export async function getF1WorkspaceMembers(): Promise<F1WorkspaceMember[]> {
  const result = await apiRequest<ApiEnvelope<F1WorkspaceMember[]>>('/workspace/members', { workspace: true });
  return result.data;
}

export type F1Observation = {
  id: string; event_type: 'PURCHASE' | 'SALE' | 'RETURN' | 'WASTAGE' | 'STOCK_ADJUSTMENT' | 'DISCOUNT';
  occurred_on: string; product_name: string | null; category_name?: string | null; supplier_name: string | null;
  quantity: string | null; stock_adjustment_direction?: 'INCREASE' | 'DECREASE' | null; unit_cost: string | null; unit_price: string | null; amount: string | null;
  currency: string; reference: string | null; notes: string | null; source_type: string;
};
export type F1Alert = {
  id: string; type: string; subject: string; title: string; severity: string;
  estimated_impact: number; currency: string; confidence: string; workflow_status: string;
  evidence: Record<string, unknown>;
};
export type F1Dashboard = {
  period_days: number; alerts: F1Alert[]; alert_count: number; open_count: number;
  observation_count: number; readiness: string;
  thresholds: { recommended: Record<string, unknown>; configured: Record<string, number>; effective: Record<string, unknown> };
  data_gaps: Record<string, unknown>;
};

const f1Base = (businessId: string) => `/workspace/businesses/${encodeURIComponent(businessId)}/profit-leakage`;
export async function getF1Dashboard(businessId: string, days: 30 | 60 | 90 = 30): Promise<F1Dashboard> {
  const result = await apiRequest<ApiEnvelope<F1Dashboard>>(`${f1Base(businessId)}/dashboard?days=${days}`, { workspace: true });
  return result.data;
}
export async function createF1Observation(businessId: string, input: Partial<F1Observation> & { event_type: string; occurred_on: string }): Promise<F1Observation> {
  const result = await apiRequest<ApiEnvelope<F1Observation>>(`${f1Base(businessId)}/observations`, { method: 'POST', body: input, workspace: true });
  return result.data;
}
export async function updateF1Settings(businessId: string, input: { minimum_samples?: number; custom_thresholds?: Record<string, number> }): Promise<unknown> {
  const result = await apiRequest<ApiEnvelope<unknown>>(`${f1Base(businessId)}/settings`, { method: 'PUT', body: input, workspace: true });
  return result.data;
}
export async function getF1AlertHistory(businessId: string, alertKey: string): Promise<Array<{ id: string; action: string; assigned_to_user_id: string | null; reason: string | null; note: string | null; acted_by_user_id: string; created_at: string }>> {
  const result = await apiRequest<ApiEnvelope<{ events: Array<{ id: string; action: string; assigned_to_user_id: string | null; reason: string | null; note: string | null; acted_by_user_id: string; created_at: string }> }>>(`${f1Base(businessId)}/alerts/${encodeURIComponent(alertKey)}/history`, { workspace: true });
  return result.data.events;
}
export async function applyF1AlertAction(businessId: string, alertKey: string, input: { action: string; reason?: string; note?: string; assigned_to_user_id?: string }): Promise<void> {
  await apiRequest(`${f1Base(businessId)}/alerts/${encodeURIComponent(alertKey)}/actions`, { method: 'POST', body: input, workspace: true });
}
export async function importF1Csv(businessId: string, file: File): Promise<{ imported_count: number }> {
  if (!activeWorkspaceId || !accessToken) throw new ApiError('Sign in and select a workspace first.', 401, 'SESSION_REQUIRED');
  const form = new FormData(); form.append('file', file);
  const response = await fetch(`${API_BASE_URL}${f1Base(businessId)}/import`, {
    method: 'POST', headers: { Accept: 'application/json', Authorization: `Bearer ${accessToken}`, 'X-Workspace-ID': activeWorkspaceId }, body: form,
  });
  const body = await response.json().catch(() => null) as ApiEnvelope<{ imported_count: number }> | ApiErrorBody | null;
  if (!response.ok) throw new ApiError((body as ApiErrorBody | null)?.error?.message ?? 'CSV import failed.', response.status);
  return (body as ApiEnvelope<{ imported_count: number }>).data;
}

export async function importF1Xlsx(businessId: string, file: File): Promise<{ imported_count: number }> {
  if (!activeWorkspaceId || !accessToken) throw new ApiError('Sign in and select a workspace first.', 401, 'SESSION_REQUIRED');
  const form = new FormData(); form.append('file', file);
  const response = await fetch(`${API_BASE_URL}${f1Base(businessId)}/import-xlsx`, {
    method: 'POST', headers: { Accept: 'application/json', Authorization: `Bearer ${accessToken}`, 'X-Workspace-ID': activeWorkspaceId }, body: form,
  });
  const body = await response.json().catch(() => null) as ApiEnvelope<{ imported_count: number }> | ApiErrorBody | null;
  if (!response.ok) throw new ApiError((body as ApiErrorBody | null)?.error?.message ?? 'XLSX import failed.', response.status);
  return (body as ApiEnvelope<{ imported_count: number }>).data;
}
