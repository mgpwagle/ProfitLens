import { useEffect, useState } from 'react';
import {
  ApiError, createExpense, correctExpense, getExpenseDashboard, getExpenses, importExpenseCsv,
  getWorkspaceFeature, updateExpenseAlert,
} from '../api/client';
import type { ExpenseAlert, ExpenseDashboard, ExpenseRecord } from '../api/client';

const categories = [
  'RENT_PREMISES', 'UTILITIES', 'PAYROLL_STAFF', 'TRANSPORT_DELIVERY',
  'REPAIRS_MAINTENANCE', 'MARKETING_ADVERTISING', 'SOFTWARE_SUBSCRIPTIONS',
  'PROFESSIONAL_FEES', 'BANK_PAYMENT_CHARGES', 'OFFICE_ADMINISTRATION',
  'PACKAGING_CONSUMABLES', 'INSURANCE_LICENCES', 'TAXES_STATUTORY_FEES', 'OTHER',
];

function localDate(): string {
  const date = new Date();
  return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

export default function ExpenseLeakDetectorPanel({ businessId, currency }: { businessId: string; currency: string }) {
  const [dashboard, setDashboard] = useState<ExpenseDashboard | null>(null);
  const [expenses, setExpenses] = useState<ExpenseRecord[]>([]);
  const [locked, setLocked] = useState(false);
  const [vendor, setVendor] = useState('');
  const [category, setCategory] = useState('OTHER');
  const [date, setDate] = useState(localDate());
  const [amount, setAmount] = useState('');
  const [reference, setReference] = useState('');
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const load = async () => {
    setBusy(true); setError('');
    try {
      const entitlement = await getWorkspaceFeature('expense_leak_detector');
      setLocked(!entitlement.enabled);
      if (!entitlement.enabled) { setDashboard(null); setExpenses([]); return; }
      const [nextDashboard, nextExpenses] = await Promise.all([
        getExpenseDashboard(businessId), getExpenses(businessId),
      ]);
      setDashboard(nextDashboard); setExpenses(nextExpenses.expenses);
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not load expense analysis.');
    } finally { setBusy(false); }
  };

  useEffect(() => { void load(); }, [businessId]);

  const money = (value: string, currencyCode = currency) => new Intl.NumberFormat(undefined, { style: 'currency', currency: currencyCode, maximumFractionDigits: 2 }).format(Number(value));
  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault(); setBusy(true); setError(''); setNotice('');
    try {
      await createExpense(businessId, { vendor_name: vendor || undefined, category, expense_date: date, amount, currency, reference: reference || undefined });
      setVendor(''); setAmount(''); setReference('');
      setNotice('Expense recorded. Detection refreshed.');
      await load();
    } catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not save expense.'); }
    finally { setBusy(false); }
  };

  const importCsv = async (file: File) => {
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await importExpenseCsv(businessId, file);
      setNotice(`Imported ${result.imported_count} expenses. Detection refreshed.`);
      await load();
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not import the CSV file.');
    } finally { setBusy(false); }
  };

  const act = async (alert: ExpenseAlert, action: 'ACKNOWLEDGED' | 'DISMISSED' | 'CONFIRMED_DUPLICATE') => {
    setBusy(true); setError('');
    try { await updateExpenseAlert(businessId, alert.id, action, note || undefined); setNote(''); setNotice('Alert action saved.'); await load(); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not update alert.'); }
    finally { setBusy(false); }
  };

  const changeCategory = async (expense: ExpenseRecord, nextCategory: string) => {
    setBusy(true); setError('');
    try { await correctExpense(businessId, expense.id, { category: nextCategory }); setNotice('Expense category corrected and audited.'); await load(); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not correct expense.'); }
    finally { setBusy(false); }
  };

  const evidenceText = (alert: ExpenseAlert) => {
    const evidence = alert.evidence;
    return Object.entries(evidence).map(([key, value]) => <div key={key}><strong>{key.replaceAll('_', ' ')}:</strong> {Array.isArray(value) ? value.join(', ') : typeof value === 'object' && value !== null ? JSON.stringify(value) : String(value ?? '—')}</div>);
  };

  return <section className="catalogue-card profitability-panel expense-panel">
    <div className="file-list-heading"><strong>Expense Leak Detector</strong><span>Owner-reviewed expense signals · no automatic changes</span></div>
    {error && <div className="notice error" role="alert">{error}</div>}
    {notice && <div className="notice info" role="status">{notice}</div>}
    {locked && <div className="notice info">Expense Leak Detector is not enabled for this workspace. It can be purchased independently; no other paid feature is required.</div>}
    {!locked && <>
      <form className="expense-entry-form" onSubmit={(event) => void submit(event)}>
        <label>Vendor<input value={vendor} maxLength={200} onChange={(event) => setVendor(event.target.value)} placeholder="Vendor / payee" /></label>
        <label>Category<select value={category} onChange={(event) => setCategory(event.target.value)}>{categories.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</select></label>
        <label>Date<input type="date" value={date} max={localDate()} onChange={(event) => setDate(event.target.value)} required /></label>
        <label>Amount ({currency})<input type="number" min="0.01" step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} required /></label>
        <label>Reference<input value={reference} maxLength={120} onChange={(event) => setReference(event.target.value)} /></label>
        <button className="button-primary" type="submit" disabled={busy || !amount}>Record expense</button>
      </form>
      <label className="expense-csv-import">Import expenses from CSV
        <input type="file" accept=".csv,text/csv" disabled={busy} onChange={(event) => {
          const file = event.target.files?.[0];
          if (file) void importCsv(file);
          event.currentTarget.value = '';
        }} />
        <small>Required columns: vendor_name, category, expense_date, amount, currency. Up to 500 rows.</small>
      </label>
      {dashboard && <>
        <div className="profitability-summary">
          <div><span>Last 30-day spend</span><strong>{dashboard.summary.expense_total === null ? 'Multiple currencies' : money(dashboard.summary.expense_total, dashboard.summary.currency ?? currency)}</strong></div>
          <div><span>Expenses recorded</span><strong>{dashboard.summary.expense_count}</strong></div>
          <div><span>Open alerts</span><strong>{dashboard.summary.open_alerts}</strong></div>
          <div><span>Data readiness</span><strong>{dashboard.readiness.replaceAll('_', ' ')}</strong></div>
        </div>
        <h3>Detected signals and evidence</h3>
        {dashboard.alerts.length === 0 ? <p className="form-footnote">No qualifying expense signals. More history may be needed; absence of an alert does not prove there is no issue.</p> :
          <div className="expense-alert-list">{dashboard.alerts.map((alert) => <article className="expense-alert" key={alert.id}>
            <div className="expense-alert-heading"><strong>{alert.title}</strong><span className={'expense-severity '+alert.severity.toLowerCase()}>{alert.severity}</span><span>{alert.workflow_status.replaceAll('_', ' ')}</span></div>
            <p>{alert.message}</p>
            <details><summary>Evidence and source records</summary><div className="expense-evidence">{evidenceText(alert)}</div></details>
            {alert.workflow_status === 'OPEN' && <div className="expense-actions">
              <input aria-label="Owner note" value={note} maxLength={500} onChange={(event) => setNote(event.target.value)} placeholder="Optional review note" />
              <button type="button" className="button-secondary" disabled={busy} onClick={() => void act(alert, 'ACKNOWLEDGED')}>Acknowledge</button>
              <button type="button" className="button-quiet" disabled={busy || !note.trim()} onClick={() => void act(alert, 'DISMISSED')}>Dismiss (reason required)</button>
              {alert.type === 'DUPLICATE_CANDIDATE' && <button type="button" className="button-secondary" disabled={busy} onClick={() => void act(alert, 'CONFIRMED_DUPLICATE')}>Confirm duplicate</button>}
            </div>}
          </article>)}</div>}
        <h3>Expense records · {expenses.length} shown</h3>
        {expenses.length === 0 ? <p className="form-footnote">Record a manual expense to begin. CSV/manual entry is available without document intake.</p> :
          <div className="csv-table-wrap"><table><thead><tr><th>Date / vendor</th><th>Category</th><th>Amount</th><th>Reference</th></tr></thead><tbody>
            {expenses.map((expense) => <tr key={expense.id}><td>{expense.expense_date}<br /><small>{expense.vendor_name ?? 'No vendor'}</small></td>
              <td><select aria-label={'Category for '+expense.vendor_name} value={expense.category} disabled={busy} onChange={(event) => void changeCategory(expense, event.target.value)}>{categories.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</select></td>
              <td>{money(expense.amount, expense.currency)}</td><td>{expense.reference ?? '—'}</td></tr>)}
          </tbody></table></div>}
        <p className="form-footnote">Duplicate matches are candidates only. Spend spikes compare two completed 30-day windows and require at least three expenses in each. Recurring changes require four comparable observations. Review the source evidence before acting.</p>
      </>}
      <button type="button" className="button-quiet" onClick={() => void load()} disabled={busy}>{busy ? 'Refreshing…' : 'Refresh expense analysis'}</button>
    </>}
  </section>;
}
