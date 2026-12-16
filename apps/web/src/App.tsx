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
  createProductAlias,
  createProductUnitConversion,
  createSupplierPriceObservation,
  getWorkspaceUnits,
  getBusinessProducts,
  getSupplierPriceHistory,
  getWorkspaceFeature,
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
import DocumentReviewPanel from './components/DocumentReviewPanel';
import ProductProfitabilityPanel from './components/ProductProfitabilityPanel';
import ExpenseLeakDetectorPanel from './components/ExpenseLeakDetectorPanel';
import ComplaintAnalysisPanel from './components/ComplaintAnalysisPanel';
import SmartPurchasingPanel from './components/SmartPurchasingPanel';
import DecisionAssistantPanel from './components/DecisionAssistantPanel';
import ProfitLeakagePanel from './components/ProfitLeakagePanel';
import SupplierPriceIntelligencePanel from './components/SupplierPriceIntelligencePanel';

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
  const [priceUnitId, setPriceUnitId] = useState('');
  const [aliasDraft, setAliasDraft] = useState('');
  const [conversionFromUnitId, setConversionFromUnitId] = useState('');
  const [conversionToUnitId, setConversionToUnitId] = useState('');
  const [conversionFactor, setConversionFactor] = useState('');
  const [priceSupplierId, setPriceSupplierId] = useState('');
  const [quotedPrice, setQuotedPrice] = useState('');
  const [priceQuantity, setPriceQuantity] = useState('1');
  const [pricePackSize, setPricePackSize] = useState('1');
  const [discountPerUnit, setDiscountPerUnit] = useState('0');
  const [priceSourceFileId, setPriceSourceFileId] = useState('');
  const [priceSourceRowNumber, setPriceSourceRowNumber] = useState('');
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

  const refreshSupplierPriceHistory = async (businessId: string, productId: string) => {
    const entitlement = await getWorkspaceFeature('supplier_price_intelligence');
    setPriceHistory(entitlement.enabled ? await getSupplierPriceHistory(businessId, productId) : null);
  };

  const loadCatalogue = async (businessId: string, availableSuppliers: BusinessParty[] = suppliers) => {
    const [unitRows, productRows] = await Promise.all([getWorkspaceUnits(), getBusinessProducts(businessId)]);
    setUnits(unitRows);
    setProducts(productRows);
    setProductUnitId(unitRows[0]?.id ?? '');
    setPriceUnitId(productRows[0]?.base_unit_id ?? unitRows[0]?.id ?? '');
    setConversionFromUnitId(unitRows[0]?.id ?? '');
    setConversionToUnitId(productRows[0]?.base_unit_id ?? unitRows[0]?.id ?? '');
    setSelectedProductId(productRows[0]?.id ?? '');
    setPriceSupplierId(availableSuppliers[0]?.id ?? '');
    if (productRows[0]) {
      await refreshSupplierPriceHistory(businessId, productRows[0].id);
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
    setPriceSupplierId('');
    setQuotedPrice('');
    setPriceQuantity('1');
    setDiscountPerUnit('0');
    setPriceSourceFileId('');
    setPriceSourceRowNumber('');
    setAliasDraft('');
    setConversionFactor('');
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
      setConversionFromUnitId(created.id);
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
      const productWithUnit = { ...created, base_unit_code: units.find((unit) => unit.id === created.base_unit_id)?.unit_code };
      setProducts((current) => [...current, productWithUnit]);
      setSelectedProductId(created.id);
      setPriceUnitId(created.base_unit_id);
      setConversionToUnitId(created.base_unit_id);
      setProductSku('');
      setProductName('');
      await refreshSupplierPriceHistory(business.id, created.id);
      setNotice('Product saved. Add supplier price observations to start price intelligence.');
    });
  };

  const handleSelectProduct = (productId: string) => {
    if (!business) return;
    void runAction(async () => {
      setSelectedProductId(productId);
      const product = products.find((item) => item.id === productId);
      setPriceUnitId(product?.base_unit_id ?? '');
      setConversionToUnitId(product?.base_unit_id ?? '');
      setPriceHistory(null);
      await refreshSupplierPriceHistory(business.id, productId);
    });
  };

  const handleCreateAlias = () => {
    if (!business || !selectedProductId || !aliasDraft.trim()) return;
    void runAction(async () => {
      await createProductAlias(business.id, selectedProductId, aliasDraft);
      setAliasDraft('');
      setNotice('Product alias saved for this business.');
    });
  };

  const handleCreateConversion = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!business || !selectedProductId || !conversionFromUnitId || !conversionToUnitId) return;
    void runAction(async () => {
      await createProductUnitConversion(business.id, selectedProductId, {
        from_unit_id: conversionFromUnitId,
        to_unit_id: conversionToUnitId,
        conversion_factor: conversionFactor,
      });
      setConversionFactor('');
      setNotice('Unit conversion confirmed and saved. One selected source unit equals the factor of target units.');
      await refreshSupplierPriceHistory(business.id, selectedProductId);
    });
  };

  const handleCreatePrice = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const selectedProduct = products.find((item) => item.id === selectedProductId);
    if (!business || !selectedProduct || !priceSupplierId || !priceUnitId) return;
    void runAction(async () => {
      await createSupplierPriceObservation(business.id, selectedProductId, {
        supplier_id: priceSupplierId,
        unit_id: priceUnitId,
        quoted_price: quotedPrice,
        quantity: priceQuantity,
        pack_size: pricePackSize,
        discount_per_unit: discountPerUnit,
        currency: workspace?.base_currency ?? 'INR',
        tax_inclusive: taxInclusive,
        observed_at: new Date().toISOString(),
        ...(priceSourceFileId ? { source_file_id: priceSourceFileId, source_row_number: Number(priceSourceRowNumber) } : {}),
      });
      setQuotedPrice('');
      setPriceQuantity('1');
      setDiscountPerUnit('0');
      setPriceSourceFileId('');
      setPriceSourceRowNumber('');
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
      setNotice(uploaded.file_name + ' was securely stored. Start a human review below; no balances or stock have changed.');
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
        setPriceSupplierId('');
        setQuotedPrice('');
        setPriceQuantity('1');
        setDiscountPerUnit('0');
        setPriceSourceFileId('');
        setPriceSourceRowNumber('');
        setAliasDraft('');
        setConversionFactor('');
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
              {businesses.length > 1 && <label>Business<select value={business?.id ?? ''} onChange={(event) => { const selected = businesses.find((item) => item.id === event.target.value); if (selected) void runAction(async () => { setBusiness(selected); setSuppliers([]); setCustomers([]); setUnits([]); setProducts([]); setSelectedProductId(''); setPriceHistory(null); setPriceSupplierId(''); setQuotedPrice(''); setPriceQuantity('1'); setDiscountPerUnit('0'); setPriceSourceFileId(''); setPriceSourceRowNumber(''); setAliasDraft(''); setConversionFactor(''); const [supplierRows, customerRows] = await Promise.all([getSuppliers(selected.id), getCustomers(selected.id)]); setSuppliers(supplierRows); setCustomers(customerRows); await loadCatalogue(selected.id, supplierRows); }); }}>{businesses.map((item) => <option key={item.id} value={item.id}>{item.legal_name}</option>)}</select></label>}
              <div className="context-card"><span className="context-label">BUSINESS PROFILE</span><strong>{business?.legal_name}</strong><span>{business?.business_code} · {business?.timezone_name}</span></div>
              <section className="catalogue-card">
                <div className="file-list-heading"><strong>Product catalogue</strong><span>Units and products for this business</span></div>
                <div className="party-columns">
                  <form className="party-form" onSubmit={handleCreateUnit}>
                    <h3>Measurement units</h3>
                    <label>Unit code<input required value={unitCode} onChange={(event) => setUnitCode(event.target.value.toUpperCase())} maxLength={32} /></label>
                    <label>Display name<input required value={unitName} onChange={(event) => setUnitName(event.target.value)} maxLength={80} /></label>
                    <label>Measurement dimension<select value={unitDimension} onChange={(event) => setUnitDimension(event.target.value)}><option value="COUNT">Count</option><option value="MASS">Mass</option><option value="VOLUME">Volume</option><option value="LENGTH">Length</option><option value="AREA">Area</option><option value="TIME">Time</option><option value="OTHER">Other</option></select></label>
                    <button className="button-quiet" type="submit" disabled={busy || !unitCode.trim() || !unitName.trim()}>Add unit</button>
                    <ul>{units.map((item) => <li key={item.id}><strong>{item.display_name}</strong><span>{item.unit_code}</span></li>)}</ul>
                  </form>
                  <form className="party-form" onSubmit={handleCreateProduct}>
                    <h3>Products</h3>
                    <label>SKU (optional)<input value={productSku} onChange={(event) => setProductSku(event.target.value.toUpperCase())} maxLength={80} /></label>
                    <label>Product name<input required value={productName} onChange={(event) => setProductName(event.target.value)} maxLength={200} /></label>
                    <label>Base unit<select required value={productUnitId} onChange={(event) => setProductUnitId(event.target.value)}><option value="">Choose a unit</option>{units.map((item) => <option key={item.id} value={item.id}>{item.unit_code} · {item.display_name}</option>)}</select></label>
                    <button className="button-quiet" type="submit" disabled={busy || !productName.trim() || !productUnitId}>Add product</button>
                    <ul>{products.map((item) => <li key={item.id}><strong>{item.name}</strong><span>{item.sku ?? 'No SKU'} · {item.base_unit_code ?? ''}</span></li>)}</ul>
                  </form>
                </div>
                {products.length > 0 && <div className="party-columns">
                  <form className="party-form" onSubmit={handleCreateConversion}>
                    <h3>Confirm pack/unit conversion</h3>
                    <label>From unit<select value={conversionFromUnitId} onChange={(event) => setConversionFromUnitId(event.target.value)}>{units.map((item) => <option key={item.id} value={item.id}>{item.unit_code} · {item.display_name}</option>)}</select></label>
                    <label>To unit<select value={conversionToUnitId} onChange={(event) => setConversionToUnitId(event.target.value)}>{units.map((item) => <option key={item.id} value={item.id}>{item.unit_code} · {item.display_name}</option>)}</select></label>
                    <label>How many target units in one source unit?<input required type="number" min="0.00000001" step="0.00000001" value={conversionFactor} onChange={(event) => setConversionFactor(event.target.value)} /></label>
                    <button className="button-quiet" type="submit" disabled={busy || !conversionFactor.trim() || !conversionFromUnitId || !conversionToUnitId || conversionFromUnitId === conversionToUnitId}>Confirm conversion</button>
                    <p className="form-footnote">Example: 1 case = 12 each. A confirmed conversion is audited and can be revoked before replacement.</p>
                  </form>
                  <div className="party-form">
                    <h3>Product aliases</h3>
                    <label>Alternate name from bills or supplier files<input value={aliasDraft} onChange={(event) => setAliasDraft(event.target.value)} maxLength={200} /></label>
                    <button className="button-quiet" type="button" onClick={handleCreateAlias} disabled={busy || !aliasDraft.trim() || !selectedProductId}>Add alias to selected product</button>
                  </div>
                </div>}
                {products.length > 0 && <div className="price-intelligence">
                  <div className="file-list-heading"><strong>Supplier price intelligence</strong><span>Manual confirmed observations</span></div>
                  <label>Product<select value={selectedProductId} onChange={(event) => handleSelectProduct(event.target.value)}>{products.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.sku ?? 'No SKU'}</option>)}</select></label>
                  <form className="price-entry" onSubmit={handleCreatePrice}>
                    <label>Supplier<select required value={priceSupplierId} onChange={(event) => setPriceSupplierId(event.target.value)}><option value="">Choose supplier</option>{suppliers.map((item) => <option key={item.id} value={item.id}>{item.display_name} · {item.code}</option>)}</select></label>
                    <label>Quoted unit<select value={priceUnitId} onChange={(event) => setPriceUnitId(event.target.value)}>{units.map((item) => <option key={item.id} value={item.id}>{item.unit_code} · {item.display_name}</option>)}</select></label>
                    <label>Gross quoted unit price ({workspace?.base_currency ?? 'INR'})<input required type="number" min="0.0001" step="0.0001" value={quotedPrice} onChange={(event) => setQuotedPrice(event.target.value)} /></label>
                    <label>Observed quantity<input required type="number" min="0.0001" step="0.0001" value={priceQuantity} onChange={(event) => setPriceQuantity(event.target.value)} /></label>
                    <label>Pack multiplier in selected unit<input required type="number" min="0.0001" step="0.0001" value={pricePackSize} onChange={(event) => setPricePackSize(event.target.value)} /></label>
                    <label>Discount per unit ({workspace?.base_currency ?? 'INR'})<input type="number" min="0" step="0.0001" value={discountPerUnit} onChange={(event) => setDiscountPerUnit(event.target.value)} /></label>
                    <label>CSV source file (optional)<select value={priceSourceFileId} onChange={(event) => { setPriceSourceFileId(event.target.value); setPriceSourceRowNumber(''); }}><option value="">Manual observation</option>{files.filter((file) => file.file_name.toLowerCase().endsWith('.csv') && (file.business_id === null || file.business_id === business?.id)).map((file) => <option key={file.id} value={file.id}>{file.file_name}</option>)}</select></label>
                    {priceSourceFileId && <label>Source row number<input required type="number" min="1" max="1000000" step="1" value={priceSourceRowNumber} onChange={(event) => setPriceSourceRowNumber(event.target.value)} /></label>}
                    <label className="checkbox-label"><input type="checkbox" checked={taxInclusive} onChange={(event) => setTaxInclusive(event.target.checked)} /> Tax inclusive</label>
                    <button className="button-quiet" type="submit" disabled={busy || !priceSupplierId || !quotedPrice.trim() || (Boolean(priceSourceFileId) && (!priceSourceRowNumber.trim() || Number(priceSourceRowNumber) < 1))}>Record price</button>
                  </form>
                  <p className="form-footnote">Price is recorded in the product base unit and workspace currency. Tax-inclusive and tax-exclusive observations are compared separately; no FX conversion is applied.</p>
                  {priceHistory && <div className="price-history">
                    <div className="price-summary"><span>{priceHistory.summary.observation_count} observations</span><span>{priceHistory.summary.normalized_count} normalized</span><span>{priceHistory.summary.latest_comparable_supplier_count} latest comparable supplier prices</span></div>
                    {priceHistory.summary.lowest_by_tax_basis.map((item) => <div className="price-lowest" key={item.tax_basis}><strong>Lowest {item.tax_basis === 'TAX_INCLUSIVE' ? 'tax-inclusive' : 'tax-exclusive'}: {item.normalized_unit_price} {item.currency}</strong><span>{item.supplier_name} · {new Date(item.observed_at).toLocaleDateString()}</span></div>)}
                    {priceHistory.summary.supplier_trends.map((item) => <div className="price-row" key={item.supplier_id + item.tax_basis}><div><strong>{item.supplier_name} · {item.tax_basis.replace('_', ' ')}</strong><span>Previous {item.previous_price} → latest {item.latest_price}</span></div><span>{item.direction} {item.change_percent}%</span></div>)}
                    {priceHistory.summary.outlier_status === 'INSUFFICIENT_DATA' && <p className="form-footnote">Outlier screening needs at least five comparable suppliers in the same tax basis.</p>}
                    {priceHistory.summary.outlier_flags.map((item) => <div className="price-lowest" key={item.supplier_id + item.tax_basis}><strong>Potential price outlier: {item.supplier_name}</strong><span>{item.normalized_unit_price} vs median {item.median_price} · {item.tax_basis.replace('_', ' ')}</span></div>)}
                    {priceHistory.prices.map((item) => <div className="price-row" key={item.id}><div><strong>{item.supplier_name}</strong><span>{item.quoted_price} {item.currency} / {item.unit_code} · net {item.normalized_unit_price ?? 'n/a'} · qty {item.quantity} · discount {item.discount_per_unit} · {item.tax_inclusive ? 'tax incl.' : 'tax excl.'}{item.source_file_name ? ` · ${item.source_file_name} row ${item.source_row_number}` : ' · Manual'}</span></div><span>{item.normalized_unit_price === null ? 'Conversion needed' : item.normalized_unit_price + ' / base unit'}</span></div>)}
                  </div>}
                </div>}
              </section>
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
              {business && <DocumentReviewPanel businessId={business.id} files={files} />}
              {business && <ProductProfitabilityPanel businessId={business.id} />}
              {business && <SupplierPriceIntelligencePanel businessId={business.id} />}
              {business && <ProfitLeakagePanel businessId={business.id} currency={workspace?.base_currency ?? 'INR'} />}
              {business && <ExpenseLeakDetectorPanel businessId={business.id} currency={workspace?.base_currency ?? 'INR'} />}
              {business && <ComplaintAnalysisPanel businessId={business.id} />}
              {business && <SmartPurchasingPanel businessId={business.id} />}
              {business && <DecisionAssistantPanel businessId={business.id} />}
              <div className="notice info">Human review, correction and approval are available. OCR and spreadsheet extraction are not configured yet. Approval saves a reviewed source-document record; it does not post inventory or accounting ledger movements.</div>
              <button className="button-quiet" type="button" onClick={() => setPhase('business')}>Add another business</button>
            </div>
          )}
        </section>
      </section>
      <footer className="app-footer">ProfitLens · Secure business workspace · Early access foundation</footer>
    </main>
  );
}
