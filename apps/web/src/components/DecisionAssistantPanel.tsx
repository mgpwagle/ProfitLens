import { useEffect, useState } from 'react';
import { ApiError, getDecisionAssistantContext } from '../api/client';
import type { DecisionAssistantContext, DecisionEvidenceSource } from '../api/client';

type Props = { businessId: string };
const today = () => new Date().toISOString().slice(0, 10);
const monthAgo = () => { const d = new Date(); d.setDate(d.getDate() - 29); return d.toISOString().slice(0, 10); };
const statusLabel: Record<string, string> = {
  AVAILABLE: 'Available', LOCKED: 'Feature locked', NEEDS_SETUP: 'Needs setup',
  NOT_ENOUGH_DATA: 'Not enough data', UNVERIFIED: 'Not verified', STALE: 'Data may be stale',
};
function SourceCard({ source }: { source: DecisionEvidenceSource }) {
  return <article className="card">
    <div className="card-heading"><div><h3>{source.label}</h3><p className="muted">{source.source} · {source.record_count === null ? '—' : source.record_count.toLocaleString()} records</p></div>
      <span className={source.status === 'AVAILABLE' ? 'badge success' : 'badge'}>{statusLabel[source.status] ?? source.status}</span></div>
    {source.evidence.map((item, index) => <div className="notice info" key={index}>
      {item.type} evidence · {item.record_count} records · {item.date_range.from} to {item.date_range.to}
      <div className="muted">Reference: {item.reference}</div>
    </div>)}
    {source.status !== 'AVAILABLE' && <p className="muted">No recommendation will be inferred from this source until its data is available and verified.</p>}
  </article>;
}
export default function DecisionAssistantPanel({ businessId }: Props) {
  const [from, setFrom] = useState(monthAgo);
  const [to, setTo] = useState(today);
  const [context, setContext] = useState<DecisionAssistantContext | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  async function load() {
    setBusy(true); setError('');
    try { setContext(await getDecisionAssistantContext(businessId, from, to)); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Unable to load business evidence.'); }
    finally { setBusy(false); }
  }
  useEffect(() => { void load(); }, [businessId]);
  return <section className="panel">
    <div className="section-heading"><div><p className="eyebrow">F10 · BUSINESS INTELLIGENCE</p><h2>AI Business Decision Assistant</h2><p className="muted">Evidence-first business overview. No unsupported AI recommendations or automatic business actions.</p></div></div>
    <form className="form-grid" onSubmit={e => { e.preventDefault(); void load(); }}>
      <label>From<input type="date" value={from} max={to} onChange={e => setFrom(e.target.value)} required /></label>
      <label>To<input type="date" value={to} min={from} max={today()} onChange={e => setTo(e.target.value)} required /></label>
      <button className="button-primary" type="submit" disabled={busy}>{busy ? 'Refreshing…' : 'Refresh evidence'}</button>
    </form>
    {error && <div className="notice error" role="alert">{error}</div>}
    {context && <>
      <div className="notice info"><strong>{context.readiness.replaceAll('_', ' ')}</strong> · {context.available_source_count} verified source(s) available · {context.period.from} to {context.period.to}
        <div className="muted">Mode: {context.mode.replaceAll('_', ' ')} · Provider generation: {context.provider_generation.toLowerCase()}</div>
      </div>
      <div className="card-grid">{context.sources.map(source => <SourceCard key={source.source} source={source} />)}</div>
      <div className="card"><h3>Decision guidance</h3><p>Recommendations are withheld until a verified metric, calculation and source record can support them. This screen currently reports evidence readiness only.</p>
        <ul>{context.limitations.map(item => <li key={item}>{item}</li>)}</ul>
      </div>
    </>}
  </section>;
}
