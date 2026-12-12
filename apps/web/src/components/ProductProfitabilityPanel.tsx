import { useEffect, useState } from 'react';
import { ApiError, getProductProfitability, getWorkspaceFeature } from '../api/client';
import type { ProductProfitabilityReport } from '../api/client';

function dateInput(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export default function ProductProfitabilityPanel({ businessId }: { businessId: string }) {
  const today = new Date();
  const [from, setFrom] = useState(dateInput(new Date(today.getFullYear(), today.getMonth(), today.getDate() - 29)));
  const [to, setTo] = useState(dateInput(today));
  const [report, setReport] = useState<ProductProfitabilityReport | null>(null);
  const [locked, setLocked] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      const entitlement = await getWorkspaceFeature('product_profitability_analysis');
      setLocked(!entitlement.enabled);
      if (!entitlement.enabled) {
        setReport(null);
        return;
      }
      setReport(await getProductProfitability(businessId, from, to));
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not load product profitability.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { void load(); }, [businessId]);

  const money = (value: string | null) => value === null ? '—' : new Intl.NumberFormat(undefined, {
    style: 'currency', currency: report?.currency ?? 'INR', maximumFractionDigits: 2,
  }).format(Number(value));

  return <section className="catalogue-card profitability-panel">
    <div className="file-list-heading"><strong>Product profitability</strong><span>Verified gross profit · source-ledger based</span></div>
    <div className="profitability-filters">
      <label>From<input type="date" value={from} max={to} onChange={(event) => setFrom(event.target.value)} /></label>
      <label>To<input type="date" value={to} min={from} onChange={(event) => setTo(event.target.value)} /></label>
      <button className="button-primary" type="button" onClick={() => void load()} disabled={loading || !from || !to}>{loading ? 'Calculating…' : 'Refresh report'}</button>
    </div>
    {error && <div className="notice error" role="alert">{error}</div>}
    {locked && <div className="notice info">Product Profitability is not included in this workspace plan. Unlock this feature to view verified product margins and cost coverage.</div>}
    {report && <>
      <div className="profitability-summary">
        <div><span>Net sales</span><strong>{money(report.net_sales)}</strong></div>
        <div><span>Verified gross profit</span><strong>{money(report.gross_profit)}</strong></div>
        <div><span>Cost coverage</span><strong>{report.cost_coverage_percent}%</strong></div>
        <div><span>Data readiness</span><strong>{report.readiness.replaceAll('_', ' ')}</strong></div>
      </div>
      {report.readiness !== 'AVAILABLE' && <div className="notice info">
        Profit is withheld where cost evidence is incomplete. Coverage threshold: {report.coverage_threshold_percent}%. Opening stock and older movements without cost snapshots are not treated as verified COGS.
      </div>}
      {report.products.length === 0 ? <p className="form-footnote">No posted sales fulfilments were found for this period.</p> :
        <div className="csv-table-wrap"><table>
          <thead><tr><th>Product</th><th>Net sales</th><th>COGS</th><th>Gross profit</th><th>Margin</th><th>Cost coverage</th><th>Status</th></tr></thead>
          <tbody>{report.products.map((row) => <tr key={row.product_id}>
            <td><strong>{row.product_name}</strong><br /><small>{row.sku ?? 'No SKU'}</small></td>
            <td>{money(row.net_sales)}</td><td>{money(row.cogs)}</td><td>{money(row.gross_profit)}</td>
            <td>{row.gross_margin_percent === null ? '—' : `${row.gross_margin_percent}%`}</td>
            <td>{row.cost_coverage_percent}%</td><td>{row.data_status.replaceAll('_', ' ')}</td>
          </tr>)}</tbody>
        </table></div>}
      <p className="form-footnote">Gross profit is net sales less verified COGS. It is not net business profit; operating expenses, payroll, rent and financing costs are not deducted.</p>
    </>}
  </section>;
}
