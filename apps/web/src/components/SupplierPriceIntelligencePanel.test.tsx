import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import SupplierPriceIntelligencePanel from './SupplierPriceIntelligencePanel';

describe('SupplierPriceIntelligencePanel', () => {
  it('renders the F2 comparison and review dashboard shell', () => {
    const markup = renderToStaticMarkup(<SupplierPriceIntelligencePanel businessId="business-1" />);
    expect(markup).toContain('Supplier price intelligence');
    expect(markup).toContain('Refresh comparison');
    expect(markup).toContain('Comparable costs');
  });
});
