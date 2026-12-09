import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import {
  ApiError,
  clearClientSession,
  createBusiness,
  createSupplier,
  createCustomer,
  createWorkspaceUnit,
  createBusinessProduct,
  createSupplierPriceObservation,
  getWorkspaceUnits,
  getBusinessProducts,
  getSupplierPriceHistory,
  getSuppliers,
  getCustomers,
  createWorkspace,
  getWorkspaces,
  getWorkspaceBusinesses,
  getWorkspaceFiles,
  login,
  logout,
  register,
  setActiveWorkspace,
  uploadWorkspaceFile,
  previewWorkspaceCsv,
} from './api/client';
import type { Business, BusinessParty, CsvPreview, Product, SupplierPriceHistory, Unit, UserProfile, Workspace, WorkspaceFile } from './api/client';

type HealthResponse = { status: string; service?: string };
type Phase = 'account' | 'workspace' | 'business' | 'documents';

export default function App() {
  const [health, setHealth] = useState<'checking' | 'online' | 'offline'>('checking');
  const [healthMessage, setHealthMessage] = useState('Checking the API connection…');
  const [phase, setPhase] = useState<Phase>('account');
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [email, setEmail] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [password, setPassword] = useState('');
  const [user, setUser] = useState<UserProfile | null>(null);
  const [workspaces, setWorkspaces] = useState<Workspace[]>([]);
  const [workspaceName, setWorkspaceName] = useState('My Business Workspace');
  const [currency, setCurrency] = useState('INR');
  const [workspace, setWorkspace] = useState<Workspace | null>(null);
  const [businesses, setBusinesses] = useState<Business[]>([]);
  const [files, setFiles] = useState<WorkspaceFile[]>([]);
  const [csvPreview, setCsvPreview] = useState<CsvPreview | null>(null);
  const [suppliers, setSuppliers] = useState<BusinessParty[]>([]);
  const [customers, setCustomers] = useState<BusinessParty[]>([]);
  const [units, setUnits] = useState<Unit[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [selectedProductId, setSelectedProductId] = useState('');
  const [priceHistory, setPriceHistory] = useState<SupplierPriceHistory | null>(null);
  const [unitCode, setUnitCode] = useState('EA');
  const [unitName, setUnitName] = useState('Each');
  const [unitDimension, setUnitDimension] = useState('COUNT');
  const [productSku, setProductSku] = useState('');
  const [productName, setProductName] = useState('');
  const [productUnitId, setProductUnitId] = useState('');
  const [priceSupplierId, setPriceSupplierId] = useState('');
  const [priceUnitId, setPriceUnitId] = useState('');
  const [quotedPrice, setQuotedPrice] = useState('');
  const [taxInclusive, setTaxInclusive] = useState(true);
  const [supplierCode, setSupplierCode] = useState('');
  const [supplierName, setSupplierName] = useState('');
  const [customerCode, setCustomerCode] = useState('');
  const [customerName, setCustomerName] = useState('');
  const [business, setBusiness] = useState<Business | null>(null);
  const [businessCode, setBusinessCode] = useState('MAIN');
  const [legalName, setLegalName] = useState('');
  const [timezone, setTimezone] = useState('Asia/Kolkata');
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  useEffect(() => {
    const controller = new AbortController();
    const apiBase = (import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1').replace(/\/$/, '');
    fetch(apiBase + '/health/live', { signal: controller.signal })
      .then(async (response) => {
        if (!response.ok) throw new Error('API unavailable');
        return response.json() as Promise<HealthResponse>;
      })
      .then((result) => {
        setHealth('online');
        setHealthMessage('Connected to ' + (result.service ?? 'ProfitLens API') + '.');
      })
      .catch(() => {
        if (controller.signal.aborted) return;
        setHealth('offline');
        setHealthMessage('API is not reachable. Start the local Docker stack and retry.');
      });
    return () => controller.abort();
  }, []);

  const runAction = async (action: () => Promise<void>) => {
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await action();
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Something went wrong. Please retry.');
    } finally {
      setBusy(false);
    }
  };

  const loadCatalogue = async (businessId: string, availableSuppliers: BusinessParty[] = suppliers) => {
    const [unitRows, productRows] = await Promise.all([getWorkspaceUnits(), getBusinessProducts(businessId)]);
    setUnits(unitRows);
    setProducts(productRows);
    setProductUnitId(unitRows[0]?.id ?? '');
    setPriceUnitId(productRows[0]?.base_unit_id ?? unitRows[0]?.id ?? '');
    setSelectedProductId(productRows[0]?.id ?? '');
    setPriceSupplierId(availableSuppliers[0]?.id ?? '');
    if (productRows[0]) {
      setPriceHistory(await getSupplierPriceHistory(businessId, productRows[0].id));
    } else {
      setPriceHistory(null);
    }
  };

  const activateWorkspace = async (selected: Workspace) => {
    setActiveWorkspace(selected.workspace_id);
    setWorkspace(selected);
    setBusinesses([]);
    setBusiness(null);
    setFiles([]);
    setCsvPreview(null);
    setSuppliers([]);
    setCustomers([]);
    setUnits([]);
    setProducts([]);
    setSelectedProductId('');
    setPriceHistory(null);
    const records = await getWorkspaceBusinesses();
    setBusinesses(records);
    setFiles(await getWorkspaceFiles());
    setCsvPreview(null);
    if (records.length === 0) {
      setPhase('business');
    } else {
      setBusiness(records[0]);
      setPhase('documents');
      const [supplierRows, customerRows] = await Promise.all([getSuppliers(records[0].id), getCustomers(records[0].id)]);
      setSuppliers(supplierRows);
      setCustomers(customerRows);
      await loadCatalogue(records[0].id, supplierRows);
    }
  };

  const handleAccount = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    void runAction(async () => {
      if (mode === 'register') {
        await register({ email, display_name: displayName, password });
      }
      const profile = await login({ email, password });
      setUser(profile);
      const available = await getWorkspaces();
      setWorkspaces(available);
      if (available.length === 0) {
        setPhase('workspace');
        return;
      }
      await activateWorkspace(available[0]);
    });
  };

  const handleCreateWorkspace = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    void runAction(async () => {
      const created = await createWorkspace({ name: workspaceName, base_currency: currency });
      const selected: Workspace = {
        workspace_id: created.workspace_id,
        name: created.name,
        base_currency: created.base_currency,
      };
      setWorkspaces((current) => [...current, selected]);
      await activateWorkspace(selected);
    });
  };

  const handleCreateBusiness = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    void runAction(async () => {
      const created = await createBusiness({
        business_code: businessCode,
        legal_name: legalName,
        timezone_name: timezone,
      });
      setBusinesses((current) => [...current, created]);
      setBusiness(created);
      setPhase('documents');
      const [supplierRows, customerRows] = await Promise.all([getSuppliers(created.id), getCustomers(created.id)]);
      setSuppliers(supplierRows);
      setCustomers(customerRows);
      await loadCatalogue(created.id, supplierRows);
      setNotice('Business profile created. You can now upload source documents.');
    });
  };

  const handleCreateUnit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    void runAction(async () => {
      const created = await createWorkspaceUnit({ unit_code: unitCode, display_name: unitName, dimension_key: unitDimension });
      setUnits((current) => [...current, created]);
      setProductUnitId(created.id);
      setPriceUnitId(created.id);
      setUnitCode('');
      setUnitName('');
      setNotice('Unit saved to this workspace.');
    });
  };

  const handleCreateProduct = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!business || !productUnitId) return;
    void runAction(async () => {
      const created = await createBusinessProduct(business.id, { sku: productSku || undefined, name: productName, base_unit_id: productUnitId });
      setProducts((current) => [...current, created]);
      setSelectedProductId(created.id);
      setProductSku('');
      setProductName('');
      setPriceHistory(await getSupplierPriceHistory(business.id, created.id));
      setNotice('Product saved. Add supplier price observations to start price intelligence.');
    });
  };

  const handleSelectProduct = (productId: string) => {
    if (!business) return;
    void runAction(async () => {
      setSelectedProductId(productId);
      const selected = products.find((item) => item.id === productId);
      setPriceUnitId(selected?.base_unit_id ?? '');
      setPriceHistory(null);
      setPriceHistory(await getSupplierPriceHistory(business.id, productId));
    });
  };

  const handleCreatePrice = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!business || !selectedProductId || !priceSupplierId || !priceUnitId) return;
    void runAction(async () => {
      await createSupplierPriceObservation(business.id, selectedProductId, {
        supplier_id: priceSupplierId,
        unit_id: priceUnitId,
        quoted_price: quotedPrice,
        currency: workspace?.base_currency ?? 'INR',
        tax_inclusive: taxInclusive,
        observed_at: new Date().toISOString(),
      });
      setQuotedPrice('');
      setPriceHistory(await getSupplierPriceHistory(business.id, selectedProductId));
      setNotice('Supplier price observation recorded and included in the comparison.');
    });
  };

  const handleCreateSupplier = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!business) return;
    void runAction(async () => {
      const created = await createSupplier(business.id, { code: supplierCode, display_name: supplierName });
      setSuppliers((current) => [...current, created]);
      if (!priceSupplierId) setPriceSupplierId(created.id);
      setSupplierCode('');
      setSupplierName('');
      setNotice('Supplier saved to this business.');
    });
  };

  const handleCreateCustomer = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!business) return;
    void runAction(async () => {
      const created = await createCustomer(business.id, { code: customerCode, display_name: customerName });
      setCustomers((current) => [...current, created]);
      setCustomerCode('');
      setCustomerName('');
      setNotice('Customer saved to this business.');
    });
  };

  const handlePreview = (fileId: string) => {
    void runAction(async () => {
      setCsvPreview(await previewWorkspaceCsv(fileId));
    });
  };

  const handleUpload = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!file) {
      setError('Choose a bill, report or spreadsheet first.');
      return;
    }
    void runAction(async () => {
      const uploaded = await uploadWorkspaceFile(file, business?.id);
      setFiles(await getWorkspaceFiles());
      setNotice(uploaded.file_name + ' was securely stored. Extraction, review and ledger posting are the next workflow stage; this upload has not changed business balances.');
      setFile(null);
      const input = document.getElementById('source-file') as HTMLInputElement | null;
      if (input) input.value = '';
    });
  };

  const handleLogout = () => {
    void runAction(async () => {
      try {
        await logout();
      } finally {
        clearClientSession();
        setUser(null);
        setWorkspace(null);
        setBusiness(null);
        setWorkspaces([]);
        setBusinesses([]);
        setFiles([]);
        setCsvPreview(null);
        setSuppliers([]);
        setCustomers([]);
        setUnits([]);
        setProducts([]);
        setSelectedProductId('');
        setPriceHistory(null);
        setPhase('account');
        setPassword('');
      }
    });
  };

  return (
    <main className="app-shell">
      <header className="app-topbar">
        <a className="brand" href="/" aria-label="ProfitLens home"><span className="brand-mark">P</span><span>ProfitLens</span></a>
        <div className="topbar-right">
          {user && <span className="signed-in">{user.display_name}</span>}
          <span className={`connection-pill ${health}`}><span className="status-dot" />{health === 'online' ? 'API online' : health === 'offline' ? 'API offline' : 'Connecting'}</span>
          {user && <button className="button-quiet" type="button" onClick={handleLogout} disabled={busy}>Sign out</button>}
        </div>
      </header>

      <section className="workspace-layout">
        <aside className="welcome-panel">
          <p className="eyebrow">BUSINESS CLARITY, BUILT FROM YOUR RECORDS</p>
          <h1>See where your business <span>makes and loses money.</span></h1>
          <p className="welcome-copy">A calmer way to understand your numbers. Start with your business profile, then bring in the records that make every insight trustworthy.</p>
          <div className={`status-card ${health}`} role="status" aria-live="polite">
            <span className="status-dot" />
            <div><strong>{health === 'online' ? 'Platform connected' : health === 'offline' ? 'Connection needed' : 'Connecting to ProfitLens'}</strong><p>{healthMessage}</p></div>
          </div>
          <div className="trust-note"><span>01</span><p>Your uploaded source files stay private to your workspace.</p></div>
          <div className="trust-note"><span>02</span><p>AI extraction will never post financial or stock changes without validation and your approval.</p></div>
        </aside>

        <section className="flow-panel">
          <div className="flow-heading">
            <div>
              <p className="eyebrow">GET STARTED</p>
              <h2>{phase === 'account' ? 'Your account' : phase === 'workspace' ? 'Create your workspace' : phase === 'business' ? 'Set up your business' : 'Bring in your records'}</h2>
              <p className="muted">{phase === 'account' ? 'Sign in or create an owner account to begin.' : phase === 'workspace' ? 'Your workspace keeps your business information private and organized.' : phase === 'business' ? 'Add the first business profile inside this workspace.' : 'Upload a supplier bill, sales report or expense document.'}</p>
            </div>
            <span className="step-badge">{phase === 'account' ? '01 / 04' : phase === 'workspace' ? '02 / 04' : phase === 'business' ? '03 / 04' : '04 / 04'}</span>
          </div>

          {error && <div className="notice error" role="alert">{error}</div>}
          {notice && <div className="notice success" role="status">{notice}</div>}

          {phase === 'account' && (
            <form className="form-stack" onSubmit={handleAccount}>
              <div className="segmented">
                <button type="button" className={mode === 'login' ? 'selected' : ''} onClick={() => setMode('login')}>Sign in</button>
                <button type="button" className={mode === 'register' ? 'selected' : ''} onClick={() => setMode('register')}>Create account</button>
              </div>
              {mode === 'register' && <label>Full name<input required autoComplete="name" value={displayName} onChange={(event) => setDisplayName(event.target.value)} placeholder="Your name" maxLength={120} /></label>}
              <label>Email address<input required type="email" autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} placeholder="you@business.com" /></label>
              <label>Password<input required type="password" autoComplete={mode === 'login' ? 'current-password' : 'new-password'} value={password} onChange={(event) => setPassword(event.target.value)} placeholder="At least 12 characters" minLength={12} /></label>
              <button className="button-primary" type="submit" disabled={busy || health === 'offline'}>{busy ? 'Please wait…' : mode === 'login' ? 'Sign in securely' : 'Create account and continue'}</button>
              <p className="form-footnote">Your session is held in memory in this browser. Sign in again after a page refresh.</p>
            </form>
          )}

          {phase === 'workspace' && (
            <form className="form-stack" onSubmit={handleCreateWorkspace}>
              <label>Workspace name<input required value={workspaceName} onChange={(event) => setWorkspaceName(event.target.value)} maxLength={160} /></label>
              <label>Base currency<select value={currency} onChange={(event) => setCurrency(event.target.value)}><option value="INR">INR — Indian Rupee</option><option value="USD">USD — US Dollar</option><option value="EUR">EUR — Euro</option><option value="GBP">GBP — Pound Sterling</option><option value="AED">AED — UAE Dirham</option></select></label>
              <button className="button-primary" type="submit" disabled={busy}>{busy ? 'Creating workspace…' : 'Create workspace'}</button>
            </form>
          )}

          {phase === 'business' && (
            <form className="form-stack" onSubmit={handleCreateBusiness}>
              <label>Business name<input required value={legalName} onChange={(event) => setLegalName(event.target.value)} placeholder="Your shop or company name" maxLength={200} /></label>
              <label>Business code<input required value={businessCode} onChange={(event) => setBusinessCode(event.target.value.toUpperCase())} maxLength={40} /></label>
              <label>Business timezone<input required value={timezone} onChange={(event) => setTimezone(event.target.value)} placeholder="Asia/Kolkata" /></label>
              <button className="button-primary" type="submit" disabled={busy}>{busy ? 'Saving profile…' : 'Save business profile'}</button>
              <p className="form-footnote">Tax, industry, branch and financial-year settings will be added in the next onboarding stage.</p>
            </form>
          )}

          {phase === 'documents' && (
            <div className="form-stack">
              {workspaces.length > 1 && <label>Workspace<select value={workspace?.workspace_id ?? ''} onChange={(event) => { const selected = workspaces.find((item) => item.workspace_id === event.target.value); if (selected) void runAction(async () => activateWorkspace(selected)); }}>{workspaces.map((item) => <option key={item.workspace_id} value={item.workspace_id}>{item.name}</option>)}</select></label>}
              <div className="context-card"><span className="context-label">ACTIVE WORKSPACE</span><strong>{workspace?.name}</strong><span>{workspace?.base_currency} base currency</span></div>
              {businesses.length > 1 && <label>Business<select value={business?.id ?? ''} onChange={(event) => { const selected = businesses.find((item) => item.id === event.target.value); if (selected) void runAction(async () => { setBusiness(selected); setSuppliers([]); setCustomers([]); setUnits([]); setProducts([]); setSelectedProductId(''); setPriceHistory(null); const [supplierRows, customerRows] = await Promise.all([getSuppliers(selected.id), getCustomers(selected.id)]); setSuppliers(supplierRows); setCustomers(customerRows); await loadCatalogue(selected.id, supplierRows); }); }}>{businesses.map((item) => <option key={item.id} value={item.id}>{item.legal_name}</option>)}</select></label>}
              <div className="context-card"><span className="context-label">BUSINESS PROFILE</span><strong>{business?.legal_name}</strong><span>{business?.business_code} · {business?.timezone_name}</span></div>
              <section className="catalogue-card">
                <div className="file-list-heading"><strong>Business relationships</strong><span>Business-scoped master records</span></div>
                <div className="party-columns">
                  <form className="party-form" onSubmit={handleCreateSupplier}>
                    <h3>Suppliers</h3>
                    <label>Supplier code<input required value={supplierCode} onChange={(event) => setSupplierCode(event.target.value.toUpperCase())} maxLength={80} /></label>
                    <label>Supplier name<input required value={supplierName} onChange={(event) => setSupplierName(event.target.value)} maxLength={200} /></label>
                    <button className="button-quiet" type="submit" disabled={busy || !supplierCode.trim() || !supplierName.trim()}>Add supplier</button>
                    <ul>{suppliers.map((item) => <li key={item.id}><strong>{item.display_name}</strong><span>{item.code}</span></li>)}</ul>
                  </form>
                  <form className="party-form" onSubmit={handleCreateCustomer}>
                    <h3>Customers</h3>
                    <label>Customer code<input required value={customerCode} onChange={(event) => setCustomerCode(event.target.value.toUpperCase())} maxLength={80} /></label>
                    <label>Customer name<input required value={customerName} onChange={(event) => setCustomerName(event.target.value)} maxLength={200} /></label>
                    <button className="button-quiet" type="submit" disabled={busy || !customerCode.trim() || !customerName.trim()}>Add customer</button>
                    <ul>{customers.map((item) => <li key={item.id}><strong>{item.display_name}</strong><span>{item.code}</span></li>)}</ul>
                  </form>
                </div>
                <p className="form-footnote">Contact details are intentionally not collected in this initial master-data step.</p>
              </section>
              <form className="upload-card" onSubmit={handleUpload}>
                <label className="file-drop" htmlFor="source-file">
                  <span className="upload-icon">↑</span>
                  <strong>{file ? file.name : 'Choose a business document'}</strong>
                  <span>Photo, PDF, CSV, XLS or XLSX · up to 20 MB</span>
                  <input id="source-file" type="file" accept="image/*,.pdf,.csv,.xls,.xlsx" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
                </label>
                <button className="button-primary" type="submit" disabled={busy || !file}>{busy ? 'Uploading securely…' : 'Upload source document'}</button>
              </form>
              {files.length > 0 && <div className="file-list"><div className="file-list-heading"><strong>Recent source files</strong><span>{files.length} shown</span></div>{files.map((item) => <div className="file-row" key={item.id}><span className="file-type">{item.mime_type.split('/').pop()?.toUpperCase() ?? 'FILE'}</span><div><strong>{item.file_name}</strong><span>{Math.ceil(item.file_size_bytes / 1024)} KB · {item.status.toLowerCase()}</span></div>{item.file_name.toLowerCase().endsWith('.csv') && <button className="preview-button" type="button" onClick={() => handlePreview(item.id)} disabled={busy}>Preview</button>}</div>)}</div>}
              {csvPreview && <section className="csv-preview">
                <div className="csv-preview-heading"><div><strong>CSV preview · {csvPreview.file_name}</strong><span>Read-only sample · {csvPreview.preview_row_count} rows{csvPreview.has_more ? ' · more rows available' : ''}</span></div><button type="button" className="button-quiet" onClick={() => setCsvPreview(null)}>Close</button></div>
                <div className="csv-table-wrap"><table><thead><tr>{csvPreview.columns.map((column) => <th key={column}>{column}</th>)}</tr></thead><tbody>{csvPreview.rows.map((row) => <tr key={row.row_number}>{csvPreview.columns.map((column) => <td key={column}>{row.values[column] ?? '—'}</td>)}</tr>)}</tbody></table></div>
                <p className="form-footnote">Preview only. No financial or inventory records have been created.</p>
              </section>}
              <div className="notice info">Upload stores the original source file only. OCR, spreadsheet parsing, human review and ledger posting are not enabled yet. No balances or inventory are changed by uploading.</div>
              <button className="button-quiet" type="button" onClick={() => setPhase('business')}>Add another business</button>
            </div>
          )}
        </section>
      </section>
      <footer className="app-footer">ProfitLens · Secure business workspace · Early access foundation</footer>
    </main>
  );
}
