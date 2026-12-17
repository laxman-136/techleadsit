// Both plans for a course open the same checkout with their own coupon.
const saleCourses = [
  ['SCM', 'Oracle Fusion SCM', 152, 'SCMESS26', 'SCMPREMIUM26'],
  ['HCM', 'Oracle Fusion HCM', 154, 'HCMESS26', 'HCMPREMIUM26'],
  ['Tech + OIC', 'Oracle Fusion Tech + OIC', 156, 'TECHESS26', 'TECHPREMIUM26'],
  ['Financials', 'Oracle Fusion Financials', 155, 'FINESS26', 'FINPREMIUM26'],
  ['Manufacturing', 'Oracle Fusion Manufacturing', 234, 'MFGESS26', 'MFGPREMIUM26'],
  ['PPM', 'Oracle Fusion PPM', 95, 'PPMESS26', 'PPMPREMIUM26'],
];

window.COURSE_OFFERS = Object.freeze(Object.fromEntries(
  saleCourses.map(([course, name, paymentId, essential, premium]) => [course, {
    name,
    paymentUrl: 'https://www.techleadsit.com/direct_payment/' + paymentId,
    offers: [
      { name: 'Essential Plan', code: essential, price: 11999, instanceMonths: 3, action: 'Continue with this plan' },
      { name: 'Premium Plan', code: premium, price: 13999, instanceMonths: 5, action: 'Get Premium Plan' },
    ],
  }])
));
