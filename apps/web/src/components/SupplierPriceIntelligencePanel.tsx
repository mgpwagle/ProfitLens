import { useEffect, useState } from 'react';
import {
  actOnSupplierPriceReview, ApiError, getSupplierPriceDashboard, getWorkspaceFeature,
} from '../api/client';
import type { SupplierPriceDashboard } from '../api/client';

export default function SupplierPriceIntelligencePanel({ businessId }: { businessId: string }) {
  const [dashboard, setDashboard] = useState<SupplierPriceDashboard | null>(null);
  const [locked, setLocked] = useState(false);
  const [assignee, setAssignee] = useState('');
  const [notes, setNotes] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const load = async () => {
    setLoading(true); setError('');
    try {
      const entitlement = await getWorkspaceFeature('supplier_price_intelligence');
      setLocked(!entitlement.enabled);
      if (!entitlement.enabled) { setDashboard(null); return; }
      setDashboard(await getSupplierPriceDashboard(businessId));
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not load supplier price intelligence.');
    } finally { setLoading(false); }
  };

  useEffect(() => { void load(); }, [businessId]);

  const act = async (alert: SupplierPriceDashboard['alerts'][number], action: 'ACKNOWLEDGE' | 'ASSIGN' | 'DISMISS' | 'RESOLVE') => {
    setError('');
    try {
      await actOnSupplierPriceReview(businessId, {
        review_key: alert.review_key, product_id: alert.product_id, supplier_id: alert.supplier_id,
        action, ...(action === 'ASSIGN' && assignee.trim() ? { assigned_to_user_id: assignee.trim() } : {}),
        ...(notes.trim() ? { notes: notes.trim() } : {}),
      });
      await load();
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not save supplier review action.');
    }
  };

  return <section className="catalogue-card supplier-intelligence-panel">
    <div className="file-list-heading"><strong>Supplier price intelligence</strong><span>Comparable costs · historical changes · review workflow</span></div>
    {error && <div className="notice error" role="alert">{error}</div>}
    {locked && <div className="notice info">Supplier Price Intelligence is not enabled for this workspace. Supplier price entry remains available.</div>}
    {!locked && <>
      <div className="profitability-filters">
        <button className="button-primary" type="button" onClick={() => void load()} disabled={loading}>{loading ? 'Refreshing…' : 'Refresh comparison'}</button>
        <span className="form-footnote">{dashboard?.summary.observation_count ?? 0} observations · {dashboard?.summary.normalized_count ?? 0} normalized</span>
      </div>
      {dashboard && <>
        <p className="form-footnote">Prices are normalized after discounts and pack size, then converted to the product base unit where a confirmed conversion exists. Tax-inclusive and tax-exclusive prices are never mixed. FX conversion is not applied.</p>
        <h3>Latest supplier comparison</h3>
        {dashboard.latest_comparisons.length === 0 ? <p className="form-footnote">No comparable supplier observations yet.</p> :
          <div className="csv-table-wrap"><table><thead><tr><th>Product</th><th>Supplier</th><th>Tax basis</th><th>Normalized unit price</th><th>Observed</th></tr></thead>
            <tbody>{dashboard.latest_comparisons.map((row, i) => <tr key={row.product_id + row.supplier_id + row.tax_basis + i}>
              <td>{row.product_name}</td><td>{row.supplier_name}</td><td>{row.tax_basis.replaceAll('_', ' ')}</td>
              <td>{row.normalized_unit_price.toFixed(4)} {dashboard.observations.find(o => o.product_id === row.product_id)?.currency ?? ''}</td><td>{new Date(row.observed_at).toLocaleDateString()}</td>
            </tr>)}</tbody></table></div>}
        <h3>Historical price trends</h3>
        {dashboard.historical_trends.length === 0 ? <p className="form-footnote">At least two observations per supplier and tax basis are needed for a trend.</p> :
          <div className="csv-table-wrap"><table><thead><tr><th>Product</th><th>Supplier</th><th>Tax basis</th><th>Previous</th><th>Latest</th><th>Change</th></tr></thead>
            <tbody>{dashboard.historical_trends.map((row) => <tr key={row.product_id + row.supplier_id + row.tax_basis}>
              <td>{row.product_name}</td><td>{row.supplier_name}</td><td>{row.tax_basis.replaceAll('_', ' ')}</td>
              <td>{row.previous_price.toFixed(4)}</td><td>{row.latest_price.toFixed(4)}</td><td>{row.direction} {row.change_percent}%</td>
            </tr>)}</tbody></table></div>}
        <h3>Price increase alerts</h3>
        {dashboard.alerts.length === 0 ? <p className="form-footnote">No increases above the {dashboard.summary.increase_alert_threshold_percent}% review threshold.</p> :
          <>
            <label>Assignee workspace member ID<input value={assignee} onChange={(e) => setAssignee(e.target.value)} placeholder="Required only when assigning" /></label>
            <label>Review note<input value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={4000} placeholder="Reason or follow-up details" /></label>
            {dashboard.alerts.map((alert) => <div className="price-row" key={alert.review_key}>
              <div><strong>{alert.product_name} · {alert.supplier_name}</strong><span>{alert.severity} · {alert.tax_basis.replaceAll('_', ' ')} · increased {alert.change_percent}% · {alert.review?.status ?? 'OPEN'}</span></div>
              <div className="profitability-filters">
                <button className="button-quiet" type="button" onClick={() => void act(alert, 'ACKNOWLEDGE')}>Acknowledge</button>
                <button className="button-quiet" type="button" onClick={() => void act(alert, 'ASSIGN')}>Assign</button>
                <button className="button-quiet" type="button" onClick={() => void act(alert, 'DISMISS')}>Dismiss</button>
                <button className="button-quiet" type="button" onClick={() => void act(alert, 'RESOLVE')}>Resolve</button>
              </div>
            </div>)}
          </>}
        <h3>Recent price evidence</h3>
        <div className="csv-table-wrap"><table><thead><tr><th>Observed</th><th>Product</th><th>Supplier</th><th>Quoted</th><th>Discount</th><th>Pack size</th><th>Normalized</th><th>Tax</th></tr></thead>
          <tbody>{dashboard.observations.slice(0, 100).map((row) => <tr key={row.id}>
            <td>{new Date(row.observed_at).toLocaleDateString()}</td><td>{row.product_name}</td><td>{row.supplier_name}</td>
            <td>{row.quoted_price}</td><td>{row.discount_per_unit}</td><td>{row.pack_size} {row.unit_code}</td>
            <td>{row.normalized_unit_price === null ? 'Conversion required' : row.normalized_unit_price.toFixed(4)}</td><td>{row.tax_basis}</td>
          </tr>)}</tbody></table></div>
      </>}
    </>}
  </section>;
}
