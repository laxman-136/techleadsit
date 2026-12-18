// Each Essential offer opens its course checkout with the matching coupon.
const saleCourses = [
  ['SCM', 'Oracle Fusion SCM', 152, 'SCMESS26'],
  ['HCM', 'Oracle Fusion HCM', 154, 'HCMESS26'],
  ['Tech + OIC', 'Oracle Fusion Tech + OIC', 156, 'TECHESS26'],
  ['Financials', 'Oracle Fusion Financials', 155, 'FINESS26'],
  ['Manufacturing', 'Oracle Fusion Manufacturing', 234, 'MFGESS26'],
  ['PPM', 'Oracle Fusion PPM', 95, 'PPMESS26'],
];

window.COURSE_OFFERS = Object.freeze(Object.fromEntries(
  saleCourses.map(([course, name, paymentId, essential]) => [course, {
    name,
    paymentUrl: 'https://www.techleadsit.com/direct_payment/' + paymentId,
    offers: [
      { name: 'Essential Plan', code: essential, price: 11999, instanceMonths: 3, action: 'Continue with this plan' },
    ],
  }])
));
