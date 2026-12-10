import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import {
  approveBusinessDocument, extractBusinessDocument, getBusinessDocument, getBusinessDocumentHistory, getBusinessDocumentRevisions, getBusinessDocuments, getWorkspaceFilePreview,
  rejectBusinessDocument, saveBusinessDocumentReview, startBusinessDocumentIntake,
} from '../api/client';
import type { BusinessDocument, DocumentHistoryEvent, DocumentLineItem, DocumentQueueItem, DocumentRevision, WorkspaceFile } from '../api/client';

type Props = { businessId: string; files: WorkspaceFile[] };
type Draft = {
  document_type: string; supplier_name: string; invoice_number: string; invoice_date: string;
  currency: string; subtotal: string; discount_total: string; tax_total: string; grand_total: string;
};

const emptyDraft: Draft = {
  document_type: 'PURCHASE_INVOICE', supplier_name: '', invoice_number: '', invoice_date: '',
  currency: 'INR', subtotal: '', discount_total: '0.00', tax_total: '', grand_total: '',
};

export default function DocumentReviewPanel({ businessId, files }: Props) {
  const [queue, setQueue] = useState<DocumentQueueItem[]>([]);
  const [selected, setSelected] = useState<BusinessDocument | null>(null);
  const [history, setHistory] = useState<DocumentHistoryEvent[]>([]);
  const [revisions, setRevisions] = useState<DocumentRevision[]>([]);
  const [sourcePreviewUrl, setSourcePreviewUrl] = useState<string | null>(null);
  const [sourcePreviewError, setSourcePreviewError] = useState('');
  const [draft, setDraft] = useState<Draft>(emptyDraft);
  const [lines, setLines] = useState('[]');
  const [rejectReason, setRejectReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const refresh = async () => setQueue(await getBusinessDocuments(businessId));
  useEffect(() => {
    if (!selected?.source_file_id) {
      setSourcePreviewUrl(null);
      setSourcePreviewError('');
      return;
    }
    let active = true;
    let objectUrl: string | null = null;
    setSourcePreviewUrl(null);
    setSourcePreviewError('');
    getWorkspaceFilePreview(selected.source_file_id)
      .then((blob) => {
        objectUrl = URL.createObjectURL(blob);
        if (active) setSourcePreviewUrl(objectUrl);
        else URL.revokeObjectURL(objectUrl);
      })
      .catch((e) => { if (active) setSourcePreviewError(e instanceof Error ? e.message : 'Original document preview unavailable.'); });
    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [businessId, selected?.source_file_id]);


  useEffect(() => {
    let active = true;
    getBusinessDocuments(businessId).then((rows) => { if (active) setQueue(rows); })
      .catch(() => { if (active) setError('Could not load the document review queue.'); });
    return () => { active = false; };
  }, [businessId]);

  const run = async (action: () => Promise<void>) => {
    setBusy(true); setError(''); setNotice('');
    try { await action(); } catch (e) { setError(e instanceof Error ? e.message : 'Document action failed.'); }
    finally { setBusy(false); }
  };

  const begin = (file: WorkspaceFile) => void run(async () => {
    const result = await startBusinessDocumentIntake(businessId, file.id);
    await refresh();
    const detail = await getBusinessDocument(businessId, result.id);
    openDetail(detail);
    const [events, snapshots] = await Promise.all([getBusinessDocumentHistory(businessId, result.id), getBusinessDocumentRevisions(businessId, result.id)]);
    setHistory(events); setRevisions(snapshots);
    setNotice(result.duplicate ? 'This file was already added. Opened the existing review.' : 'Document added to review. No business balances or stock have changed.');
  });

  const open = (id: string) => void run(async () => {
    const [detail, events, snapshots] = await Promise.all([getBusinessDocument(businessId, id), getBusinessDocumentHistory(businessId, id), getBusinessDocumentRevisions(businessId, id)]);
    openDetail(detail); setHistory(events); setRevisions(snapshots);
  });
  const openDetail = (doc: BusinessDocument) => {
    setSelected(doc);
    setDraft({
      document_type: doc.document_type === 'UNKNOWN' ? 'PURCHASE_INVOICE' : doc.document_type,
      supplier_name: doc.supplier_name ?? '', invoice_number: doc.invoice_number ?? '',
      invoice_date: doc.invoice_date ?? '', currency: doc.currency ?? 'INR',
      subtotal: doc.subtotal ?? '', discount_total: doc.discount_total ?? '0.00',
      tax_total: doc.tax_total ?? '', grand_total: doc.grand_total ?? '',
    });
    setLines(JSON.stringify(doc.line_items ?? [], null, 2));
  };

  const save = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!selected) return;
    void run(async () => {
      const parsed = JSON.parse(lines) as DocumentLineItem[];
      if (!Array.isArray(parsed)) throw new Error('Line items must be a JSON array.');
      const result = await saveBusinessDocumentReview(businessId, selected.id, {
        ...draft, line_items: parsed,
      });
      const [detail, events, snapshots] = await Promise.all([getBusinessDocument(businessId, selected.id), getBusinessDocumentHistory(businessId, selected.id), getBusinessDocumentRevisions(businessId, selected.id)]);
      setSelected(detail); setHistory(events); setRevisions(snapshots); await refresh();
      setNotice(result.approval_allowed ? 'Review saved. Validation passed; you may approve this source record.' : `Review saved with ${result.validation_errors.length} validation issue(s). Correct them before approval.`);
    });
  };

  const extract = () => {
    if (!selected) return;
    void run(async () => {
      const result = await extractBusinessDocument(businessId, selected.id);
      const [detail, events, snapshots] = await Promise.all([getBusinessDocument(businessId, selected.id), getBusinessDocumentHistory(businessId, selected.id), getBusinessDocumentRevisions(businessId, selected.id)]);
      setSelected(detail); setHistory(events); setRevisions(snapshots);
      setNotice(`Extraction returned unverified values with ${Object.keys(result.field_confidence ?? {}).length} confidence scores. Verify and correct them before approval.`);
    });
  };

  const approve = () => {
    if (!selected) return;
    void run(async () => {
      const result = await approveBusinessDocument(businessId, selected.id);
      await refresh(); setSelected(null);
      setNotice(result.already_recorded ? 'This document was already recorded; no duplicate was created.' : 'Approved source document recorded once. It has not posted inventory or accounting ledger movements.');
    });
  };

  const reject = () => {
    if (!selected) return;
    void run(async () => {
      await rejectBusinessDocument(businessId, selected.id, rejectReason);
      await refresh(); setSelected(null); setRejectReason('');
      setNotice('Document rejected. No business balances or stock have changed.');
    });
  };

  return <section className="document-review-panel">
    <div className="file-list-heading"><strong>Document review queue</strong><span>{queue.length} documents</span></div>
    {error && <div className="notice error" role="alert">{error}</div>}
    {notice && <div className="notice info" role="status">{notice}</div>}
    <div className="file-list">
      {files.filter((f) => f.status === 'AVAILABLE').map((f) => <div className="file-row" key={f.id}>
        <span className="file-type">NEW</span><div><strong>{f.file_name}</strong><span>Start a human review · {f.mime_type}</span></div>
        <button className="preview-button" type="button" disabled={busy} onClick={() => begin(f)}>Review bill</button>
      </div>)}
      {queue.map((doc) => <div className="file-row" key={doc.id}>
        <span className="file-type">{doc.status === 'RECORDED' ? 'DONE' : 'REVIEW'}</span>
        <div><strong>{doc.supplier_name || 'Supplier not entered'} · {doc.invoice_number || 'Invoice not entered'}</strong>
          <span>{doc.source_format} · {doc.status.toLowerCase()} · {doc.grand_total ? `${doc.currency ?? ''} ${doc.grand_total}` : 'Total pending'}</span></div>
        <button className="preview-button" type="button" disabled={busy} onClick={() => open(doc.id)}>Open</button>
      </div>)}
      {queue.length === 0 && files.length === 0 && <p className="form-footnote">Upload a bill to begin its review.</p>}
    </div>
    {selected && <form className="csv-preview document-review-form" onSubmit={save}>
      <div className="csv-preview-heading"><div><strong>Review extracted information</strong><span>{selected.source_format} · {selected.status} · version {selected.review_version}</span></div>
        <button type="button" className="button-quiet" onClick={() => setSelected(null)}>Close</button></div>
      <div className="notice info">OCR provider: {String(selected.extraction_payload?.state ?? 'not available')}. Verify every field against the original bill. Nothing is automatically posted.</div>
      {sourcePreviewError && <div className="notice info">{sourcePreviewError}</div>}
      {sourcePreviewUrl && <section className="source-document-preview">
        <strong>Original uploaded bill</strong>
        {selected.source_format === 'PDF'
          ? <iframe title="Original bill PDF" src={sourcePreviewUrl} />
          : <img src={sourcePreviewUrl} alt="Original uploaded bill" />}
      </section>}
      <div className="form-grid">
        <label>Document type<select value={draft.document_type} onChange={e => setDraft({...draft, document_type:e.target.value})}>
          <option value="PURCHASE_INVOICE">Purchase invoice</option><option value="SALES_INVOICE">Sales invoice</option>
          <option value="EXPENSE_RECEIPT">Expense receipt</option><option value="OTHER">Other</option></select></label>
        <label>Supplier / issuer<input value={draft.supplier_name} onChange={e => setDraft({...draft,supplier_name:e.target.value})}/></label>
        <label>Invoice number<input value={draft.invoice_number} onChange={e => setDraft({...draft,invoice_number:e.target.value})}/></label>
        <label>Invoice date<input type="date" value={draft.invoice_date} onChange={e => setDraft({...draft,invoice_date:e.target.value})}/></label>
        <label>Currency<input maxLength={3} value={draft.currency} onChange={e => setDraft({...draft,currency:e.target.value.toUpperCase()})}/></label>
        <label>Subtotal<input inputMode="decimal" value={draft.subtotal} onChange={e => setDraft({...draft,subtotal:e.target.value})}/></label>
        <label>Discount total<input inputMode="decimal" value={draft.discount_total} onChange={e => setDraft({...draft,discount_total:e.target.value})}/></label>
        <label>Tax total<input inputMode="decimal" value={draft.tax_total} onChange={e => setDraft({...draft,tax_total:e.target.value})}/></label>
        <label>Grand total<input inputMode="decimal" value={draft.grand_total} onChange={e => setDraft({...draft,grand_total:e.target.value})}/></label>
      </div>
      <label>Line items (JSON) <textarea rows={8} value={lines} onChange={e => setLines(e.target.value)} spellCheck={false}/></label>
      {Boolean(selected.extraction_payload?.field_confidence) && <details className="document-evidence">
        <summary>Extraction confidence and source references</summary>
        <pre>{JSON.stringify({ field_confidence: selected.extraction_payload.field_confidence, source_references: selected.extraction_payload.source_references }, null, 2)}</pre>
      </details>}
      {selected.validation_errors?.length > 0 && <div className="notice error"><strong>Validation issues</strong><ul>{selected.validation_errors.map((x,i)=><li key={i}>{x.code}{x.line ? ` · line ${x.line}` : ''}</li>)}</ul></div>}
      <div className="document-review-actions">
        <button className="preview-button" type="button" disabled={busy || selected.status === 'RECORDED'} onClick={extract}>Run AI extraction</button>
        <button className="button-primary" type="submit" disabled={busy || selected.status === 'RECORDED'}>Save corrections & validate</button>
        <button className="preview-button" type="button" disabled={busy || selected.status !== 'NEEDS_REVIEW'} onClick={approve}>Approve & record</button>
        <input aria-label="Rejection reason" placeholder="Reason for rejection" value={rejectReason} onChange={e => setRejectReason(e.target.value)}/>
        <button className="button-quiet" type="button" disabled={busy || rejectReason.trim().length < 3} onClick={reject}>Reject</button>
      </div>
      <section className="document-history">
        <strong>Document activity history</strong>
        {history.map((event) => <div className="document-history-row" key={event.id}>
          <span>{event.event_type.replaceAll('BUSINESS_DOCUMENT_', '').replaceAll('_', ' ').toLowerCase()}</span>
          <time>{new Date(event.created_at).toLocaleString()}</time>
        </div>)}
      </section>
      <section className="document-history">
        <strong>Immutable revision snapshots</strong>
        {revisions.map((revision) => <div className="document-history-row" key={revision.id}>
          <span>v{revision.revision_number} · {revision.event_type.replaceAll('_', ' ').toLowerCase()} · {String(revision.snapshot.status ?? '')}</span>
          <time>{new Date(revision.created_at).toLocaleString()}</time>
        </div>)}
        {revisions.length === 0 && <span className="form-footnote">No revision snapshots are available yet.</span>}
      </section>
      <p className="form-footnote">Approval creates a single reviewed source-document record. Inventory, sales and accounting ledgers are not yet updated by this milestone.</p>
    </form>}
  </section>;
}
