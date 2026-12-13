import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ApiError, askDecisionAssistant, decideDecisionProposal, getDecisionAssistantContext, getDecisionConversations, getDecisionConversation, sendDecisionFeedback } from '../api/client';
import type { DecisionAssistantContext, DecisionEvidenceSource, F10AskResult } from '../api/client';

type Props = { businessId: string };
const today = () => new Date().toISOString().slice(0, 10);
const monthAgo = () => { const d = new Date(); d.setDate(d.getDate() - 29); return d.toISOString().slice(0, 10); };
const statusLabel: Record<string, string> = { AVAILABLE: 'Available', LOCKED: 'Feature locked', NEEDS_SETUP: 'Needs setup', NOT_ENOUGH_DATA: 'Not enough data', UNVERIFIED: 'Not verified', STALE: 'Data may be stale' };
function SourceCard({ source }: { source: DecisionEvidenceSource }) {
  return <article className="card"><div className="card-heading"><div><h3>{source.label}</h3><p className="muted">{source.source} · {source.record_count === null ? '—' : source.record_count.toLocaleString()} records</p></div><span className={source.status === 'AVAILABLE' ? 'badge success' : 'badge'}>{statusLabel[source.status] ?? source.status}</span></div>
    {source.evidence.map((item, index) => <div className="notice info" key={index}>{item.type} evidence · {item.record_count} records · {item.date_range.from} to {item.date_range.to}<div className="muted">Reference: {item.reference}</div></div>)}
  </article>;
}
export default function DecisionAssistantPanel({ businessId }: Props) {
  const [from, setFrom] = useState(monthAgo); const [to, setTo] = useState(today);
  const [context, setContext] = useState<DecisionAssistantContext | null>(null);
  const [question, setQuestion] = useState('What were my total expenses?');
  const [result, setResult] = useState<F10AskResult | null>(null);
  const [conversations, setConversations] = useState<Array<{id:string;title:string;updated_at:string}>>([]);
  const [historyMessages, setHistoryMessages] = useState<Array<Record<string, unknown>>>([]);
  const [busy, setBusy] = useState(false); const [error, setError] = useState(''); const [notice, setNotice] = useState('');
  async function load() {
    setBusy(true); setError('');
    try { const [ctx, history] = await Promise.all([getDecisionAssistantContext(businessId, from, to), getDecisionConversations(businessId)]); setContext(ctx); setConversations(history); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Unable to load business evidence.'); }
    finally { setBusy(false); }
  }
  useEffect(() => { void load(); }, [businessId]);
  async function ask(e: FormEvent) {
    e.preventDefault(); setBusy(true); setError(''); setNotice('');
    try { const r = await askDecisionAssistant(businessId, { question, from, to, ...(result?.conversation_id ? {conversation_id:result.conversation_id} : {}) }); setResult(r); setHistoryMessages([]); setNotice(`Question processed · ${r.usage.used}/${r.usage.limit} ${r.usage.tier} questions used this month.`); setConversations(await getDecisionConversations(businessId)); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'The question could not be processed.'); }
    finally { setBusy(false); }
  }
  async function openConversation(id: string) {
    setBusy(true); setError('');
    try { const r = await getDecisionConversation(businessId,id); setHistoryMessages(r.messages); setResult(null); setNotice('Conversation history loaded.'); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to load conversation.'); }
    finally { setBusy(false); }
  }
  async function feedback(messageId: string, rating: 'HELPFUL'|'NOT_HELPFUL'|'REPORT_ISSUE') {
    try { await sendDecisionFeedback(businessId,messageId,{rating}); setNotice('Feedback saved.'); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Feedback could not be saved.'); }
  }
  async function decide(proposalId: string, decision: 'CONFIRMED'|'DISMISSED') {
    try { const r = await decideDecisionProposal(businessId,proposalId,decision); setNotice(`Owner decision recorded: ${r.status}. No business action was executed.`); if(result) setResult({...result,proposals:result.proposals.map(p=>p.id===proposalId?{...p,status:r.status}:p)}); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Decision could not be saved.'); }
  }
  return <section className="panel">
    <div className="section-heading"><div><p className="eyebrow">F10 · BUSINESS INTELLIGENCE</p><h2>AI Business Decision Assistant</h2><p className="muted">Grounded answers from verified business records. Unsupported questions are declined rather than guessed.</p></div></div>
    <form className="form-grid" onSubmit={e=>{e.preventDefault();void load();}}>
      <label>From<input type="date" value={from} max={to} onChange={e=>setFrom(e.target.value)} required /></label>
      <label>To<input type="date" value={to} min={from} max={today()} onChange={e=>setTo(e.target.value)} required /></label>
      <button className="button-quiet" type="submit" disabled={busy}>Refresh evidence</button>
    </form>
    {error && <div className="notice error" role="alert">{error}</div>}{notice && <div className="notice info" role="status">{notice}</div>}
    {context && <><div className="notice info"><strong>{context.readiness.replaceAll('_',' ')}</strong> · {context.available_source_count} verified source(s) · {context.period.from} to {context.period.to}<div className="muted">Provider-generated answers are disabled; supported answers use deterministic calculations.</div></div>
      <div className="card-grid">{context.sources.map(s=><SourceCard key={s.source} source={s}/>)}</div></>}
    <div className="card"><h3>Ask about your business</h3><p className="muted">Currently supported: posted expense totals and complaint counts. Other question types receive an explicit abstention.</p>
      <form onSubmit={ask}><label>Your question<textarea value={question} onChange={e=>setQuestion(e.target.value)} minLength={3} maxLength={1000} required rows={3}/></label><button className="button-primary" disabled={busy||!question.trim()}>{busy?'Processing…':'Ask decision assistant'}</button></form>
    </div>
    {result && <div className="card"><div className="card-heading"><h3>Answer</h3><span className="badge">{result.answer.status} · {(result.answer.confidence*100).toFixed(0)}% confidence</span></div><p>{result.answer.answer}</p>
      <p className="muted">{result.answer.confidence_reason}</p>
      {result.answer.facts.length>0 && <><h4>Calculated facts</h4><pre>{JSON.stringify(result.answer.facts,null,2)}</pre></>}
      {result.answer.calculations.map((c,i)=><p key={i}><strong>{c.name}</strong>: {c.formula} ({c.version})</p>)}
      {result.answer.citations.map((c,i)=><div className="notice info" key={i}>Source {c.source} · {c.table}<div>Reference: {c.reference}</div><div>Period: {c.period.from} to {c.period.to}</div></div>)}
      {result.answer.limitations.map((x,i)=><p className="muted" key={i}>{x}</p>)}
      <div className="button-row"><button className="button-quiet" onClick={()=>void feedback(result.message_id,'HELPFUL')}>Helpful</button><button className="button-quiet" onClick={()=>void feedback(result.message_id,'NOT_HELPFUL')}>Not helpful</button><button className="button-quiet" onClick={()=>void feedback(result.message_id,'REPORT_ISSUE')}>Report issue</button></div>
      {result.proposals.map(p=><div className="notice info" key={p.id}><strong>Suggested action — owner review required</strong><p>{p.description}</p><p>Status: {p.status}</p>{p.status==='PENDING'&&<div className="button-row"><button className="button-primary" onClick={()=>void decide(p.id,'CONFIRMED')}>Confirm suggestion</button><button className="button-quiet" onClick={()=>void decide(p.id,'DISMISSED')}>Dismiss</button></div>}</div>)}
      <p className="muted">Confirming records your decision only. It does not execute a purchase, payment, refund, price change or ledger operation.</p>
    </div>}
    {historyMessages.length>0 && <div className="card"><h3>Conversation messages</h3>{historyMessages.map((m,i)=><div key={String(m.id??i)} className="notice info"><strong>{String(m.role)}</strong><p>{String(m.content)}</p></div>)}</div>}
    <div className="card"><h3>Conversation history</h3>{conversations.length===0?<p className="muted">No saved conversations yet.</p>:conversations.map(c=><button className="button-quiet" key={c.id} onClick={()=>void openConversation(c.id)}>{c.title||'Business question'} · {new Date(c.updated_at).toLocaleString()}</button>)}</div>
  </section>;
}
