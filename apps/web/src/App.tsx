import { useEffect, useState } from 'react';
import { apiRequest, ApiError } from './api/client';

type HealthResponse = { status: string; service?: string };

export default function App() {
  const [health, setHealth] = useState<'checking' | 'online' | 'offline'>('checking');
  const [message, setMessage] = useState('Checking the API connection…');

  useEffect(() => {
    const controller = new AbortController();
    apiRequest<HealthResponse>('/health/live', { signal: controller.signal })
      .then((result) => {
        setHealth('online');
        setMessage(`Connected to ${result.service ?? 'ProfitLens API'}.`);
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return;
        setHealth('offline');
        setMessage(error instanceof ApiError ? error.message : 'API is not reachable. Start the local API and try again.');
      });
    return () => controller.abort();
  }, []);

  return (
    <main className="shell">
      <header className="topbar">
        <a className="brand" href="/" aria-label="ProfitLens home"><span className="brand-mark">P</span> ProfitLens</a>
        <span className="environment">PLATFORM FOUNDATION</span>
      </header>
      <section className="hero">
        <p className="eyebrow">BUSINESS CLARITY, BUILT FROM YOUR RECORDS</p>
        <h1>See where your business<br /><span>makes and loses money.</span></h1>
        <p className="intro">Your business workspace is being prepared. Connect the API to continue with secure setup and your first business profile.</p>
        <div className={`status-card ${health}`} role="status" aria-live="polite">
          <span className="status-dot" />
          <div><strong>{health === 'online' ? 'API connected' : health === 'offline' ? 'API not connected' : 'Connecting'}</strong><p>{message}</p></div>
        </div>
      </section>
      <footer>ProfitLens · Early platform foundation · No customer data should be entered yet</footer>
    </main>
  );
}
