import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const jsonResponse = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });

describe('ProfitLens web API client', () => {
  beforeEach(() => {
    vi.resetModules();
    vi.unstubAllGlobals();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('sends registration, bearer auth, workspace context and session operations using API envelopes', async () => {
    const requests: Array<{ url: string; init?: RequestInit }> = [];
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        requests.push({ url, init });
        const path = new URL(url).pathname;

        if (path.endsWith('/auth/register')) {
          return jsonResponse({ data: { user: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } } }, 201);
        }
        if (path.endsWith('/auth/login')) {
          return jsonResponse({ data: { token: 'test-access-token', expires_at: '2099-01-01T00:00:00Z', user: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } } });
        }
        if (path.endsWith('/me')) {
          return jsonResponse({ data: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } });
        }
        if (path.endsWith('/workspaces') && init?.method === 'POST') {
          return jsonResponse({ data: { workspace_id: 'w-1', name: 'Retail', base_currency: 'INR' } }, 201);
        }
        if (path.endsWith('/workspaces')) {
          return jsonResponse({ data: [{ workspace_id: 'w-1', name: 'Retail', base_currency: 'INR' }] });
        }
        if (path.endsWith('/workspace/businesses')) return jsonResponse({ data: [{ id: 'b-1' }] });
        if (path.endsWith('/workspace/units') && init?.method === 'POST') return jsonResponse({ data: { id: 'u-2', unit_code: 'BOX', display_name: 'Box', dimension_key: 'COUNT' } }, 201);
        if (path.endsWith('/workspace/units')) return jsonResponse({ data: [{ id: 'u-1', unit_code: 'EA', display_name: 'Each', dimension_key: 'COUNT' }] });
        if (path.endsWith('/products/p-1/supplier-prices') && init?.method === 'POST') return jsonResponse({ data: { id: 'price-1', status: 'CONFIRMED' } }, 201);
        if (path.endsWith('/products/p-1/supplier-prices')) return jsonResponse({ data: { product_id: 'p-1', prices: [], summary: { observation_count: 0, normalized_count: 0, unit_conversion_required_count: 0, latest_comparable_supplier_count: 0, supplier_trends: [], outlier_flags: [], outlier_method: 'MEDIAN_ABSOLUTE_DEVIATION_3X', outlier_groups_evaluated: 0, outlier_status: 'INSUFFICIENT_DATA', lowest_by_tax_basis: [], currency_basis: null, fx_conversion_applied: false, tax_inclusive_and_exclusive_compared_separately: true } } });
        if (path.endsWith('/products/p-1/aliases')) return jsonResponse({ data: { id: 'alias-1', product_id: 'p-1', alias: 'Milk Pack', normalized_alias: 'milk pack' } }, 201);
        if (path.endsWith('/products/p-1/unit-conversions')) return jsonResponse({ data: { id: 'conversion-1', status: 'CONFIRMED' } }, 201);
        if (path.endsWith('/products') && init?.method === 'POST') return jsonResponse({ data: { id: 'p-2', sku: 'SKU-2', name: 'Product Two', normalized_name: 'product two', status: 'ACTIVE', base_unit_id: 'u-1' } }, 201);
        if (path.endsWith('/products')) return jsonResponse({ data: [{ id: 'p-1', sku: 'SKU-1', name: 'Product One', normalized_name: 'product one', status: 'ACTIVE', base_unit_id: 'u-1', base_unit_code: 'EA' }] });
        if (path.endsWith('/suppliers') && init?.method === 'POST') return jsonResponse({ data: { id: 's-2', code: 'SUP-2', display_name: 'Supplier Two', status: 'ACTIVE' } }, 201);
        if (path.endsWith('/suppliers')) return jsonResponse({ data: [{ id: 's-1', code: 'SUP-1', display_name: 'Supplier One', status: 'ACTIVE' }] });
        if (path.endsWith('/customers') && init?.method === 'POST') return jsonResponse({ data: { id: 'c-2', code: 'CUS-2', display_name: 'Customer Two', status: 'ACTIVE' } }, 201);
        if (path.endsWith('/customers')) return jsonResponse({ data: [{ id: 'c-1', code: 'CUS-1', display_name: 'Customer One', status: 'ACTIVE' }] });
        if (path.endsWith('/workspace/files') && init?.method !== 'POST') return jsonResponse({ data: [{ id: 'f-1', file_name: 'invoice.pdf', status: 'AVAILABLE' }] });
        if (path.endsWith('/workspace/files/f-1/csv-preview')) return jsonResponse({ data: { file_id: 'f-1', file_name: 'stock.csv', columns: ['SKU', 'Quantity'], rows: [{ row_number: 2, values: { SKU: 'A-1', Quantity: '5' }, validation_state: 'REVIEW_REQUIRED', errors: [] }], preview_row_count: 1, has_more: false, preview_only: true, posting_enabled: false } });
        if (path.endsWith('/workspace/features/F1')) {
          return jsonResponse({ data: { feature_key: 'F1', enabled: true } });
        }
        if (path.endsWith('/auth/sessions/s-1') && init?.method === 'DELETE') {
          return jsonResponse({ data: { revoked: true } });
        }
        if (path.endsWith('/auth/sessions')) {
          return jsonResponse({ data: [{ id: 's-1', device_name: 'Web' }] });
        }
        if (path.endsWith('/auth/logout')) return jsonResponse({ data: { revoked: true } });
        return jsonResponse({ error: { code: 'NOT_FOUND', message: 'Not found' } }, 404);
      }),
    );

    const api = await import('./client');
    await api.register({ email: 'owner@example.com', display_name: 'Owner', password: 'a-very-long-secret' });
    await api.login({ email: 'owner@example.com', password: 'a-very-long-secret' });
    expect(await api.getCurrentUser()).toMatchObject({ id: 'u-1' });
    expect(await api.getWorkspaces()).toHaveLength(1);
    await api.createWorkspace({ name: 'Retail', base_currency: 'INR' });
    api.setActiveWorkspace('w-1');
    expect(await api.getWorkspaceBusinesses()).toEqual([{ id: 'b-1' }]);
    expect(await api.getWorkspaceUnits()).toMatchObject([{ id: 'u-1' }]);
    expect(await api.getBusinessProducts('b-1')).toMatchObject([{ id: 'p-1' }]);
    expect(await api.getSupplierPriceHistory('b-1', 'p-1')).toMatchObject({ summary: { observation_count: 0 } });
    expect(await api.createWorkspaceUnit({ unit_code: 'BOX', display_name: 'Box', dimension_key: 'COUNT' })).toMatchObject({ id: 'u-2' });
    expect(await api.createBusinessProduct('b-1', { sku: 'SKU-2', name: 'Product Two', base_unit_id: 'u-1' })).toMatchObject({ id: 'p-2' });
    expect(await api.createProductAlias('b-1', 'p-1', 'Milk Pack')).toMatchObject({ id: 'alias-1' });
    expect(await api.createProductUnitConversion('b-1', 'p-1', { from_unit_id: 'u-2', to_unit_id: 'u-1', conversion_factor: '12' })).toMatchObject({ status: 'CONFIRMED' });
    expect(await api.createSupplierPriceObservation('b-1', 'p-1', { supplier_id: 's-1', unit_id: 'u-1', quoted_price: '12.50', currency: 'INR', tax_inclusive: true, observed_at: '2026-12-08T10:00:00Z' })).toMatchObject({ status: 'CONFIRMED' });
    expect(await api.getWorkspaceFiles()).toMatchObject([{ id: 'f-1', status: 'AVAILABLE' }]);
    expect(await api.getSuppliers('b-1')).toMatchObject([{ id: 's-1' }]);
    expect(await api.getCustomers('b-1')).toMatchObject([{ id: 'c-1' }]);
    expect(await api.createSupplier('b-1', { code: 'SUP-2', display_name: 'Supplier Two' })).toMatchObject({ id: 's-2' });
    expect(await api.createCustomer('b-1', { code: 'CUS-2', display_name: 'Customer Two' })).toMatchObject({ id: 'c-2' });
    expect(await api.previewWorkspaceCsv('f-1')).toMatchObject({ preview_only: true, posting_enabled: false, rows: [{ values: { SKU: 'A-1' } }] });
    expect(await api.getWorkspaceFeature('F1')).toMatchObject({ enabled: true });
    expect(await api.getSessions()).toHaveLength(1);
    expect(await api.revokeSession('s-1')).toBe(true);
    await api.logout();

    const meRequest = requests.find((request) => new URL(request.url).pathname.endsWith('/me'));
    expect(new Headers(meRequest?.init?.headers).get('Authorization')).toBe('Bearer test-access-token');
    const businessRequest = requests.find((request) => new URL(request.url).pathname.endsWith('/workspace/businesses'));
    expect(new Headers(businessRequest?.init?.headers).get('X-Workspace-ID')).toBe('w-1');
    expect(requests.some((request) => request.url.includes('/auth/sessions/s-1'))).toBe(true);
  });

  it('clears the in-memory session after an unauthorized response', async () => {
    let calls = 0;
    const requestHeaders: Headers[] = [];
    vi.stubGlobal('fetch', vi.fn(async (_input: RequestInfo | URL, init?: RequestInit) => {
      calls += 1;
      requestHeaders.push(new Headers(init?.headers));
      if (calls === 1) {
        return jsonResponse({ data: { token: 'test-access-token', expires_at: '2099-01-01T00:00:00Z', user: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } } });
      }
      if (calls === 2) {
        return jsonResponse({ error: { code: 'UNAUTHENTICATED', message: 'Authentication is required.' } }, 401);
      }
      return jsonResponse({ data: { status: 'ok' } });
    }));

    const api = await import('./client');
    await api.login({ email: 'owner@example.com', password: 'a-very-long-secret' });
    await expect(api.getCurrentUser()).rejects.toMatchObject({ status: 401, code: 'UNAUTHENTICATED' });
    await api.apiRequest('/health/live');
    expect(calls).toBe(3);
    expect(requestHeaders[2].has('Authorization')).toBe(false);
  });
  it('clears an expired in-memory token before making a protected request', async () => {
    const fetchMock = vi.fn(async () => jsonResponse({ data: { status: 'ok' } }));
    vi.stubGlobal('fetch', fetchMock);
    const api = await import('./client');
    api.setAccessToken('expired-token', '2000-01-01T00:00:00Z');
    await expect(api.apiRequest('/me')).rejects.toMatchObject({ status: 401, code: 'SESSION_EXPIRED' });
    expect(fetchMock).not.toHaveBeenCalled();
  });


  it('creates a business profile and uploads a file with tenant context using multipart form data', async () => {
    const requests: Array<{ url: string; init?: RequestInit }> = [];
    vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = String(input);
      requests.push({ url, init });
      if (new URL(url).pathname.endsWith('/auth/login')) {
        return jsonResponse({ data: { token: 'test-access-token', expires_at: '2099-01-01T00:00:00Z', user: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } } });
      }
      if (new URL(url).pathname.endsWith('/workspace/businesses') && init?.method === 'POST') {
        return jsonResponse({ data: { id: 'b-1', business_code: 'MAIN', legal_name: 'Main Store', timezone_name: 'Asia/Kolkata', status: 'ACTIVE' } }, 201);
      }
      if (new URL(url).pathname.endsWith('/workspace/files')) {
        return jsonResponse({ data: { id: 'f-1', business_id: 'b-1', file_name: 'invoice.pdf', mime_type: 'application/pdf', file_size_bytes: 100, sha256: 'a'.repeat(64), created_at: '2026-12-09T00:00:00Z' } }, 201);
      }
      return jsonResponse({ error: { code: 'NOT_FOUND', message: 'Not found' } }, 404);
    }));

    const api = await import('./client');
    await api.login({ email: 'owner@example.com', password: 'a-very-long-secret' });
    api.setActiveWorkspace('w-1');
    await expect(api.createBusiness({ business_code: 'MAIN', legal_name: 'Main Store', timezone_name: 'Asia/Kolkata' }))
      .resolves.toMatchObject({ id: 'b-1' });
    const file = new File(['invoice'], 'invoice.pdf', { type: 'application/pdf' });
    await expect(api.uploadWorkspaceFile(file, 'b-1')).resolves.toMatchObject({ id: 'f-1' });

    const upload = requests.find((request) => new URL(request.url).pathname.endsWith('/workspace/files'));
    expect(upload?.init?.method).toBe('POST');
    expect(new Headers(upload?.init?.headers).get('X-Workspace-ID')).toBe('w-1');
    expect(new Headers(upload?.init?.headers).get('Authorization')).toBe('Bearer test-access-token');
    expect(upload?.init?.body).toBeInstanceOf(FormData);
    expect(new Headers(upload?.init?.headers).has('Content-Type')).toBe(false);
  });


  it('loads the F2 comparison dashboard and posts supplier review actions with workspace scope', async () => {
    const requests: Array<{ url: string; init?: RequestInit }> = [];
    vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = String(input);
      requests.push({ url, init });
      const path = new URL(url).pathname;
      if (path.endsWith('/auth/login')) return jsonResponse({ data: { token: 'test-access-token', expires_at: '2099-01-01T00:00:00Z', user: { id: 'u-1', email: 'owner@example.com', display_name: 'Owner' } } });
      if (path.endsWith('/supplier-price-intelligence')) return jsonResponse({ data: {
        observations: [], latest_comparisons: [], historical_trends: [], alerts: [],
        summary: { observation_count: 0, normalized_count: 0, tax_basis_separated: true, fx_conversion_applied: false, increase_alert_threshold_percent: 10 },
      } });
      if (path.endsWith('/supplier-price-reviews/actions')) return jsonResponse({ data: { review_key: 'rk-1', status: 'OPEN', action: 'ACKNOWLEDGE' } });
      return jsonResponse({ error: { code: 'NOT_FOUND', message: 'Not found' } }, 404);
    }));
    const api = await import('./client');
    await api.login({ email: 'owner@example.com', password: 'a-very-long-secret' });
    api.setActiveWorkspace('w-1');
    await expect(api.getSupplierPriceDashboard('b-1')).resolves.toMatchObject({
      summary: { tax_basis_separated: true, increase_alert_threshold_percent: 10 },
    });
    await expect(api.actOnSupplierPriceReview('b-1', {
      review_key: 'rk-1', product_id: 'p-1', supplier_id: 's-1', action: 'ACKNOWLEDGE', notes: 'Checked',
    })).resolves.toMatchObject({ status: 'OPEN' });
    const dashboard = requests.find((request) => new URL(request.url).pathname.endsWith('/supplier-price-intelligence'));
    const action = requests.find((request) => new URL(request.url).pathname.endsWith('/supplier-price-reviews/actions'));
    expect(new Headers(dashboard?.init?.headers).get('X-Workspace-ID')).toBe('w-1');
    expect(JSON.parse(String(action?.init?.body))).toMatchObject({ review_key: 'rk-1', action: 'ACKNOWLEDGE' });
  });

});
