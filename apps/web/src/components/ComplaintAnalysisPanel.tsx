import { useEffect, useState } from 'react';\nimport type { FormEvent } from 'react';
import {
  actOnComplaint, createComplaint, getComplaints, getComplaintDashboard,
  getComplaintDetail, importComplaintCsv, updateComplaint,
} from '../api/client';
import type { ComplaintCase, ComplaintDashboard } from '../api/client';

type Props={businessId:string};
const channels=['IN_PERSON','PHONE','EMAIL','MESSAGING','SOCIAL','WEBSITE','REVIEW_SITE','FEEDBACK_FORM','OTHER'];
const categories=['PRODUCT_QUALITY','WRONG_ITEM','MISSING_ITEM','PRICING_BILLING','DELIVERY_WAIT','STAFF_SERVICE','CLEANLINESS_SAFETY','AVAILABILITY','REFUND_RETURN','COMMUNICATION','OTHER','UNCLASSIFIED'];
const today=()=>new Date().toISOString().slice(0,10);
export default function ComplaintAnalysisPanel({businessId}:Props){
 const [cases,setCases]=useState<ComplaintCase[]>([]);const [dashboard,setDashboard]=useState<ComplaintDashboard|null>(null);
 const [text,setText]=useState('');const [channel,setChannel]=useState('OTHER');const [date,setDate]=useState(today());
 const [busy,setBusy]=useState(false);const [error,setError]=useState('');const [notice,setNotice]=useState('');
 const [selected,setSelected]=useState<ComplaintCase|null>(null);const [reason,setReason]=useState('');const [resolution,setResolution]=useState('');
 async function load(){setBusy(true);setError('');try{const [list,stats]=await Promise.all([getComplaints(businessId),getComplaintDashboard(businessId)]);setCases(list.cases);setDashboard(stats);}catch(e){setError(e instanceof Error?e.message:'Unable to load complaints.');}finally{setBusy(false);}}
 useEffect(()=>{void load();},[businessId]);
 async function submit(e:FormEvent){e.preventDefault();setBusy(true);setError('');try{await createComplaint(businessId,{occurred_at:new Date(date+'T12:00:00').toISOString(),channel,original_text:text});setText('');setNotice('Complaint recorded. Review the suggested category before acting.');await load();}catch(e){setError(e instanceof Error?e.message:'Unable to save complaint.');}finally{setBusy(false);}}
 async function upload(file:File){setBusy(true);setError('');try{const result=await importComplaintCsv(businessId,file);setNotice(`Imported ${result.imported_count} complaint cases.`);await load();}catch(e){setError(e instanceof Error?e.message:'CSV import failed.');}finally{setBusy(false);}}
 async function openCase(item:ComplaintCase){setBusy(true);try{const d=await getComplaintDetail(businessId,item.id);setSelected(d.case);}catch(e){setError(e instanceof Error?e.message:'Unable to open case.');}finally{setBusy(false);}}
 async function action(item:ComplaintCase,actionName:string){setBusy(true);setError('');try{await actOnComplaint(businessId,item.id,actionName,reason,resolution);setReason('');setResolution('');setSelected(null);await load();}catch(e){setError(e instanceof Error?e.message:'Unable to update case.');}finally{setBusy(false);}}
 async function correct(item:ComplaintCase,category:string){setBusy(true);try{await updateComplaint(businessId,item.id,{issue_category:category});await load();if(selected?.id===item.id)setSelected({...item,issue_category:category,review_required:false});}catch(e){setError(e instanceof Error?e.message:'Correction failed.');}finally{setBusy(false);}}
 return <section className="catalogue-card complaint-panel">
  <div className="file-list-heading"><strong>Customer Complaint Analysis</strong><span>F8 · Independent feature</span></div>
  <p className="form-footnote">Record feedback, review suggested themes and track resolution. Original complaint text is preserved; classifications are suggestions, not conclusions.</p>
  {error&&<div className="notice error" role="alert">{error}</div>}{notice&&<div className="notice success">{notice}</div>}
  <form className="party-form" onSubmit={submit}>
   <h3>Record a complaint</h3>
   <div className="complaint-entry">
    <label>Date<input type="date" value={date} onChange={e=>setDate(e.target.value)} required/></label>
    <label>Channel<select value={channel} onChange={e=>setChannel(e.target.value)}>{channels.map(v=><option key={v}>{v}</option>)}</select></label>
   </div>
   <label>Original feedback<textarea value={text} onChange={e=>setText(e.target.value)} minLength={3} maxLength={12000} required placeholder="Enter the customer's original feedback…"/></label>
   <button className="button-primary" disabled={busy||text.trim().length<3}>Record complaint</button>
  </form>
  <label className="expense-csv-import">Import complaint cases from CSV
   <input type="file" accept=".csv,text/csv" disabled={busy} onChange={e=>{const f=e.target.files?.[0];if(f)void upload(f);e.currentTarget.value='';}}/>
   <small>Required columns: occurred_at, channel, original_text. Optional: source_reference, customer_reference, product_reference, issue_category, severity. Up to 500 rows.</small>
  </label>
  {dashboard&&<div className="profitability-summary">
   <div><span>Cases</span><strong>{dashboard.total_cases}</strong></div><div><span>Open</span><strong>{dashboard.open_cases}</strong></div>
   <div><span>Resolved</span><strong>{dashboard.resolved_cases}</strong></div><div><span>Needs review</span><strong>{dashboard.review_required}</strong></div>
  </div>}
  {dashboard&&<><h3>Recurring themes · evidence-backed</h3>{dashboard.themes.length?dashboard.themes.map(t=><div className="price-row" key={t.category}><div><strong>{t.category.replaceAll('_',' ')}</strong><span>{t.count} cases · {t.case_ids.length} linked records</span></div><span>Evidence threshold met</span></div>):<p className="form-footnote">No theme has reached the minimum of five cases in this period. Small samples are not generalized.</p>}
  <p className="form-footnote">Median time from acknowledgement to resolution: {dashboard.median_resolution_seconds===null?'Not enough resolved cases':Math.round(dashboard.median_resolution_seconds/3600)+' hours'} · {dashboard.resolution_sample_count} measured of {dashboard.resolution_denominator} cases. Unresolved cases are excluded.</p></>}
  <h3>Complaint register · {cases.length} shown</h3>
  {cases.length===0?<p className="form-footnote">No complaints yet. Manual entry and CSV import work without customer, product or support integrations.</p>:
   <div className="csv-table-wrap"><table><thead><tr><th>Date</th><th>Category</th><th>Severity</th><th>Status</th><th>Review</th><th/></tr></thead><tbody>{cases.map(c=><tr key={c.id}><td>{c.occurred_at.slice(0,10)}</td><td><select aria-label="Complaint category" value={c.issue_category} disabled={busy} onChange={e=>void correct(c,e.target.value)}>{categories.map(v=><option key={v}>{v}</option>)}</select></td><td>{c.severity}</td><td>{c.status}</td><td>{c.review_required?'Required':'Reviewed'}</td><td><button className="preview-button" type="button" disabled={busy} onClick={()=>void openCase(c)}>Open</button></td></tr>)}</tbody></table></div>}
  {selected&&<div className="csv-preview"><div className="csv-preview-heading"><div><strong>Complaint case detail</strong><span>{selected.id} · {selected.channel}</span></div><button className="button-quiet" type="button" onClick={()=>setSelected(null)}>Close</button></div>
   <p>{selected.original_text}</p><p className="form-footnote">Suggested category: {selected.classification_label??'Unclassified'} · confidence {selected.classification_confidence??'0'} · {selected.review_required?'Human review required':'Owner-reviewed category'}</p>
   {selected.status==='NEW'&&<button className="button-quiet" disabled={busy} onClick={()=>void action(selected,'ACKNOWLEDGED')}>Acknowledge</button>}
   {['ACKNOWLEDGED','IN_PROGRESS','REOPENED','AWAITING_CUSTOMER'].includes(selected.status)&&<><input placeholder="Resolution summary (required to resolve)" value={resolution} onChange={e=>setResolution(e.target.value)}/><button className="button-quiet" disabled={busy||!resolution.trim()} onClick={()=>void action(selected,'RESOLVED')}>Resolve</button><button className="button-quiet" disabled={busy} onClick={()=>void action(selected,'IN_PROGRESS')}>Mark in progress</button></>}
   {['RESOLVED','CLOSED'].includes(selected.status)&&<><input placeholder="Reason for reopening" value={reason} onChange={e=>setReason(e.target.value)}/><button className="button-quiet" disabled={busy||!reason.trim()} onClick={()=>void action(selected,'REOPENED')}>Reopen</button></>}
   {selected.status==='RESOLVED'&&<button className="button-quiet" disabled={busy} onClick={()=>void action(selected,'CLOSED')}>Close case</button>}
   {selected.status!=='DISMISSED'&&selected.status!=='CLOSED'&&<><input placeholder="Dismissal reason" value={reason} onChange={e=>setReason(e.target.value)}/><button className="button-quiet" disabled={busy||!reason.trim()} onClick={()=>void action(selected,'DISMISSED')}>Dismiss</button></>}
  </div>}
  <button type="button" className="button-quiet" disabled={busy} onClick={()=>void load()}>{busy?'Loading…':'Refresh complaints'}</button>
 </section>;
}
