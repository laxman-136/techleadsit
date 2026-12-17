// Course-specific offer configuration. Add only confirmed coupons and payment
// links here. Empty arrays intentionally render one pending card, not a fake offer.
// WordPress keeps checkout disabled until the configured payment totals are verified.
window.COURSE_OFFERS = Object.freeze({
  'SCM': { name: 'Oracle Fusion SCM', price: 11999, offers: [
    { code: 'NEWYEARSPL', price: 11999, paymentUrl: 'https://www.techleadsit.com/direct_payment/152' }
  ] },
  'HCM': { name: 'Oracle Fusion HCM', price: 11999, offers: [] },
  'Tech + OIC': { name: 'Oracle Fusion Tech + OIC', price: 11999, offers: [] },
  'Financials': { name: 'Oracle Fusion Financials', price: 11999, offers: [] },
  'Manufacturing': { name: 'Oracle Fusion Manufacturing', price: 11999, offers: [] },
  'PPM': { name: 'Oracle Fusion PPM', price: 11999, offers: [] }
});
