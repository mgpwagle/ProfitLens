import { useEffect, useState } from 'react';
import {
  ApiError, assignProductCategory, createProductCategory, getProductCategories,
  getProductProfitability, getWorkspaceFeature,
} from '../api/client';
import type { ProductCategory, ProductProfitabilityReport } from '../api/client';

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
  const [categories, setCategories] = useState<ProductCategory[]>([]);
  const [newCategory, setNewCategory] = useState('');
  const [locked, setLocked] = useState(false);
  const [loading, setLoading] = useState(false);
  const [savingCategory, setSavingCategory] = useState(false);
  const [error, setError] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      const entitlement = await getWorkspaceFeature('product_profitability_analysis');
      setLocked(!entitlement.enabled);
      if (!entitlement.enabled) {
        setReport(null);
        setCategories([]);
        return;
      }
      const [nextReport, nextCategories] = await Promise.all([
        getProductProfitability(businessId, from, to),
        getProductCategories(businessId),
      ]);
      setReport(nextReport);
      setCategories(nextCategories);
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

  const addCategory = async () => {
    const name = newCategory.trim();
    if (!name) return;
    setSavingCategory(true);
    setError('');
    try {
      const category = await createProductCategory(businessId, name);
      setCategories((current) => [...current, category].sort((a, b) => a.name.localeCompare(b.name)));
      setNewCategory('');
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not create category.');
    } finally {
      setSavingCategory(false);
    }
  };

  const changeCategory = async (productId: string, categoryId: string) => {
    setError('');
    try {
      await assignProductCategory(businessId, productId, categoryId || null);
      await load();
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Could not update product category.');
    }
  };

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
      <p className="form-footnote">Quantity coverage: {report.costed_quantity} / {report.eligible_quantity} base units · Calculated {new Date(report.calculated_at).toLocaleString()}</p>
      {report.readiness !== 'AVAILABLE' && <div className="notice info">
        Profit is withheld where cost evidence is incomplete. Coverage threshold: {report.coverage_threshold_percent}%. Opening stock and older movements without cost snapshots are not treated as verified COGS.
      </div>}

      <h3>Monthly trend</h3>
      {report.trends.length === 0 ? <p className="form-footnote">No monthly trend data is available.</p> :
        <div className="csv-table-wrap"><table>
          <thead><tr><th>Month</th><th>Net sales</th><th>COGS</th><th>Gross profit</th><th>Cost coverage</th></tr></thead>
          <tbody>{report.trends.map((row) => <tr key={row.period}>
            <td>{row.period}</td><td>{money(row.net_sales)}</td><td>{money(row.cogs)}</td>
            <td>{money(row.gross_profit)}</td><td>{row.cost_coverage_percent}%</td>
          </tr>)}</tbody>
        </table></div>}

      <div className="profitability-category-tools">
        <strong>Product categories</strong>
        <div className="profitability-filters">
          <label>New category<input value={newCategory} maxLength={120} onChange={(event) => setNewCategory(event.target.value)} placeholder="e.g. Beverages" /></label>
          <button className="button-secondary" type="button" onClick={() => void addCategory()} disabled={savingCategory || !newCategory.trim()}>{savingCategory ? 'Saving…' : 'Add category'}</button>
        </div>
      </div>

      <h3>Category performance</h3>
      {report.categories.length === 0 ? <p className="form-footnote">No category data for this period.</p> :
        <div className="csv-table-wrap"><table>
          <thead><tr><th>Category</th><th>Products</th><th>Net sales</th><th>COGS</th><th>Gross profit</th></tr></thead>
          <tbody>{report.categories.map((row) => <tr key={row.category_id ?? 'uncategorized'}>
            <td>{row.category_name}</td><td>{row.product_count}</td><td>{money(row.net_sales)}</td><td>{money(row.cogs)}</td><td>{money(row.gross_profit)}</td>
          </tr>)}</tbody>
        </table></div>}

      <h3>Product performance</h3>
      {report.products.length === 0 ? <p className="form-footnote">No posted sales fulfilments were found for this period.</p> :
        <div className="csv-table-wrap"><table>
          <thead><tr><th>Product / category</th><th>Gross sales</th><th>Discounts</th><th>Returns</th><th>Net sales</th><th>COGS</th><th>Gross profit</th><th>Margin</th><th>Contribution</th><th>Cost coverage</th><th>Status</th></tr></thead>
          <tbody>{report.products.map((row) => <tr key={row.product_id}>
            <td><strong>{row.product_name}</strong><br /><small>{row.sku ?? 'No SKU'}</small>
              <select aria-label={`Category for ${row.product_name}`} value={row.category_id ?? ''} onChange={(event) => void changeCategory(row.product_id, event.target.value)}>
                <option value="">Uncategorized</option>
                {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
              </select>
              <details><summary>Source records ({row.sources.length})</summary>
                <ul>{row.sources.map((source) => <li key={source.fulfilment_id}>
                  {source.fulfilled_date} · fulfilment {source.fulfilment_id} · transaction {source.transaction_id}
                </li>)}</ul>
              </details>
            </td>
            <td>{money(row.gross_sales)}</td><td>{money(row.discounts)}</td><td>{money(row.returned_sales)}</td>
            <td>{money(row.net_sales)}</td><td>{money(row.cogs)}</td><td>{money(row.gross_profit)}</td>
            <td>{row.gross_margin_percent === null ? '—' : `${row.gross_margin_percent}%`}</td>
            <td>{row.contribution_share_percent === null ? '—' : `${row.contribution_share_percent}%`}</td>
            <td>{row.cost_coverage_percent}%</td><td>{row.data_status.replaceAll('_', ' ')}</td>
          </tr>)}</tbody>
        </table></div>}
      <p className="form-footnote">Gross profit is net sales less verified COGS. It is not net business profit; operating expenses, payroll, rent and financing costs are not deducted. Returns are attributed to the original fulfilment cohort, including returns posted after the selected fulfilment period.</p>
    </>}
  </section>;
}
