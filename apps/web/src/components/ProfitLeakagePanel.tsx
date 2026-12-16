import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import {
  applyF1AlertAction, createF1Observation, getF1AlertHistory, getF1Dashboard, getF1WorkspaceMembers, importF1Csv, importF1Xlsx, updateF1Settings,
} from '../api/client';
import type { F1Dashboard, F1Observation, F1WorkspaceMember } from '../api/client';

type Props = { businessId: string; currency: string };

export default function ProfitLeakagePanel({ businessId, currency }: Props) {
  const [dashboard, setDashboard] = useState<F1Dashboard | null>(null);
  const [days, setDays] = useState<30 | 60 | 90>(30);
  const [eventType, setEventType] = useState<F1Observation['event_type']>('PURCHASE');
  const [occurredOn, setOccurredOn] = useState(new Date().toISOString().slice(0, 10));
  const [product, setProduct] = useState('');
  const [category, setCategory] = useState('');
  const [supplier, setSupplier] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [stockDirection, setStockDirection] = useState<'INCREASE' | 'DECREASE'>('DECREASE');
  const [unitCost, setUnitCost] = useState('');
  const [unitPrice, setUnitPrice] = useState('');
  const [amount, setAmount] = useState('');
  const [threshold, setThreshold] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [history, setHistory] = useState<Record<string, Array<{ id: string; action: string; reason: string | null; note: string | null; created_at: string }>>>({});
  const [members, setMembers] = useState<F1WorkspaceMember[]>([]);
  const [assignee, setAssignee] = useState('');

  const refresh = useCallback(async () => {
    const data = await getF1Dashboard(businessId, days);
    setDashboard(data);
    const configured = data.thresholds.configured.cost_increase_percent;
    setThreshold(configured === undefined ? '' : String(configured));
  }, [businessId, days]);

  useEffect(() => { void refresh().catch((e: Error) => setError(e.message)); }, [refresh]);
  useEffect(() => { void getF1WorkspaceMembers().then(setMembers).catch(() => setMembers([])); }, []);

  const run = async (work: () => Promise<void>) => {
    setBusy(true); setError(''); setMessage('');
    try { await work(); } catch (e) { setError(e instanceof Error ? e.message : 'Request failed.'); }
    finally { setBusy(false); }
  };

  const submitObservation = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    void run(async () => {
      await createF1Observation(businessId, {
        event_type: eventType, occurred_on: occurredOn, product_name: product || undefined, category_name: category || undefined,
        supplier_name: supplier || undefined, quantity: quantity || undefined,
        stock_adjustment_direction: eventType === 'STOCK_ADJUSTMENT' ? stockDirection : undefined,
        unit_cost: unitCost || undefined, unit_price: unitPrice || undefined,
        amount: amount || undefined, currency,
      });
      setMessage('Business observation saved.');
      setProduct(''); setCategory(''); setSupplier(''); setUnitCost(''); setUnitPrice(''); setAmount('');
      await refresh();
    });
  };

  const importFile = () => {
    if (!file) return;
    void run(async () => {
      const result = file.name.toLowerCase().endsWith('.xlsx') ? await importF1Xlsx(businessId, file) : await importF1Csv(businessId, file);
      setMessage(`Imported ${result.imported_count} rows successfully.`);
      setFile(null);
      await refresh();
    });
  };

  const saveThreshold = () => void run(async () => {
    await updateF1Settings(businessId, { custom_thresholds: threshold.trim() ? { cost_increase_percent: Number(threshold) } : {} });
    setMessage('Your custom threshold was saved.');
    await refresh();
  });

  return <section className="catalogue-card f1-panel">
    <div className="file-list-heading"><strong>AI Profit Leakage Detector</strong><span>Independent feature · manual entry, CSV and XLSX import</span></div>
    <div className="price-summary">
      <label>Alert history
        <select value={days} onChange={(e) => setDays(Number(e.target.value) as 30 | 60 | 90)}>
          <option value={30}>Last 30 days</option><option value={60}>Last 60 days</option><option value={90}>Last 90 days</option>
        </select>
      </label>
      <span>{dashboard?.observation_count ?? 0} records</span>
      <span>{dashboard?.open_count ?? 0} open alerts</span>
      <span>{dashboard?.readiness === 'AVAILABLE' ? 'Analysis available' : 'Building business history'}</span>
    </div>
    {error && <div className="notice error">{error}</div>}
    {message && <div className="notice info">{message}</div>}
    <div className="party-columns">
      <form className="party-form" onSubmit={submitObservation}>
        <h3>Record business data</h3>
        <label>Record type<select value={eventType} onChange={(e) => setEventType(e.target.value as F1Observation['event_type'])}>
          <option value="PURCHASE">Purchase / supplier cost</option><option value="SALE">Sale</option>
          <option value="RETURN">Customer return</option><option value="WASTAGE">Wastage / damage</option>
          <option value="STOCK_ADJUSTMENT">Stock adjustment</option><option value="DISCOUNT">Discount</option>
        </select></label>
        <label>Date<input required type="date" value={occurredOn} onChange={(e) => setOccurredOn(e.target.value)} /></label>
        <label>Product / item<input value={product} onChange={(e) => setProduct(e.target.value)} maxLength={200} /></label>
        <label>Category (for category margin analysis)<input value={category} onChange={(e) => setCategory(e.target.value)} maxLength={160} /></label>
        <label>Supplier (optional)<input value={supplier} onChange={(e) => setSupplier(e.target.value)} maxLength={200} /></label>
        <label>Quantity<input type="number" min="0.0001" step="0.0001" value={quantity} onChange={(e) => setQuantity(e.target.value)} /></label>
        {eventType === 'STOCK_ADJUSTMENT' && <label>Stock movement<select value={stockDirection} onChange={(e) => setStockDirection(e.target.value as 'INCREASE' | 'DECREASE')}><option value="DECREASE">Stock decrease</option><option value="INCREASE">Stock increase</option></select></label>}
        <label>Unit cost ({currency})<input type="number" min="0" step="0.0001" value={unitCost} onChange={(e) => setUnitCost(e.target.value)} /></label>
        <label>Unit selling price ({currency})<input type="number" min="0" step="0.0001" value={unitPrice} onChange={(e) => setUnitPrice(e.target.value)} /></label>
        <label>Recorded amount ({currency})<input type="number" min="0" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
        <button className="button-quiet" type="submit" disabled={busy}>Save record</button>
      </form>
      <div className="party-form">
        <h3>Import CSV / XLSX</h3>
        <p className="form-footnote">CSV: event_type, occurred_on plus optional product/supplier/quantity/cost/price/amount/currency/reference/notes. XLSX: first worksheet must be a purchase or sales invoice table with document_type, invoice_date, description, quantity, rate and line_total columns.</p>
        <label>CSV or XLSX file<input type="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
        <button className="button-quiet" type="button" disabled={busy || !file} onClick={importFile}>Import CSV / XLSX data</button>
        <h3>Threshold control</h3>
        <p className="form-footnote">AI-recommended baseline uses your recorded history. Set a custom percentage to override it. For example, a historical unit cost of ₹30 gives a data-based 15% guide of ₹4.50, not a generic ₹10 amount.</p>
        <label>Purchase-cost increase threshold (%)<input type="number" min="0.01" max="500" step="0.01" placeholder={String(dashboard?.thresholds.recommended.cost_increase_percent ?? 15)} value={threshold} onChange={(e) => setThreshold(e.target.value)} /></label>
        <button className="button-quiet" type="button" disabled={busy} onClick={saveThreshold}>Save my threshold</button>
        <p className="form-footnote">Recommended absolute unit-cost change: {String(dashboard?.thresholds.recommended.cost_increase_absolute ?? 'Needs more history')} {currency}. Statistical recommendation; not an LLM-generated conclusion.</p>
      </div>
    </div>
    <div className="file-list">
      <div className="file-list-heading"><strong>Potential leakage and anomalies</strong><span>{dashboard?.alert_count ?? 0} findings</span></div>
      {dashboard?.alerts.length === 0 && <p className="form-footnote">No supported alerts for this period. Missing or insufficient data suppresses unsupported claims.</p>}
      {dashboard?.alerts.map((alert) => <article className="price-row" key={alert.id}>
        <div><strong>{alert.title} · {alert.severity}</strong><span>{alert.subject} · Estimated impact {alert.estimated_impact.toFixed(2)} {alert.currency} · {alert.confidence} confidence · {alert.workflow_status}</span>
          <small>{JSON.stringify(alert.evidence)}</small></div>
        <div className="f1-actions">
          <button className="preview-button" type="button" disabled={busy} onClick={() => void run(async () => { await applyF1AlertAction(businessId, alert.id, { action: 'ACKNOWLEDGED' }); await refresh(); })}>Acknowledge</button>
          <button className="preview-button" type="button" disabled={busy} onClick={() => { const reason = window.prompt('Reason for dismissing this alert?'); if (reason?.trim()) void run(async () => { await applyF1AlertAction(businessId, alert.id, { action: 'DISMISSED', reason }); await refresh(); }); }}>Dismiss</button>
          <select aria-label="Assign alert to workspace member" value={assignee} onChange={(event) => setAssignee(event.target.value)}>
            <option value="">Assign to…</option>{members.map((member) => <option key={member.user_id} value={member.user_id}>{member.display_name} · {member.role_key}</option>)}
          </select>
          <button className="preview-button" type="button" disabled={busy || !assignee} onClick={() => void run(async () => { await applyF1AlertAction(businessId, alert.id, { action: 'ASSIGNED', assigned_to_user_id: assignee }); await refresh(); })}>Assign</button>
          <button className="preview-button" type="button" disabled={busy} onClick={() => void run(async () => { await applyF1AlertAction(businessId, alert.id, { action: 'RESOLVED' }); await refresh(); })}>Resolve</button>
          <button className="preview-button" type="button" disabled={busy} onClick={() => void run(async () => { const events = await getF1AlertHistory(businessId, alert.id); setHistory((current) => ({ ...current, [alert.id]: events })); })}>History</button>
        </div>
        {history[alert.id] && <div className="f1-history">{history[alert.id].map((event) => <small key={event.id}>{event.action} · {new Date(event.created_at).toLocaleString()} {event.reason ? `· ${event.reason}` : ''} {event.note ? `· ${event.note}` : ''}</small>)}</div>}
      </article>)}
    </div>
    <p className="form-footnote">Alerts are advisory. A detected anomaly is not proof of theft or fraud. Evidence and source record IDs are included for owner review.</p>
  </section>;
}
