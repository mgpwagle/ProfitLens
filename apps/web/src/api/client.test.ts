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

});
