// Single source of truth for the sale: plans, coupons and payment routes.
// Edit this file to change a coupon, a payment link or the sale end time.
//
// Routing rules
//  - SCM, HCM, Financials, Tech + OIC and WMS: one Tech Leads IT payment page per course.
//    The Essential or Premium coupon decides the plan at that checkout.
//  - Manufacturing and PPM: one Razorpay link per plan and per region.
//    Mobile numbers with +91 go to the "gst" link (amount + GST).
//    Every other country code goes to the "nogst" link (amount only).
window.TLIT_SALE = Object.freeze({
  saleEnd: "2026-12-31T23:59:59+05:30", // 31 Dec 2026, 11:59 PM IST
  saleEndLabel: "31 Dec 2026, 11:59 PM IST",
  razorpayBase: "https://rzp.io/rzp/",
  // Set to a URL that accepts POST JSON to store leads. Empty = not connected (preview).
  leadEndpoint: "",
  // Funnel tracking (see tracking.js and TRACKING.md). endpoint = WordPress URL that accepts POST JSON. Empty = events stay in the browser (dataLayer + tlit:track).
  tracking: Object.freeze({ endpoint: "" }),
  plans: Object.freeze({
    essential: { label: "Essential", price: 11999, instance: "3 months" },
    premium: { label: "Premium", price: 13999, instance: "5 months" }
  }),
  courses: Object.freeze({
    scm: { name: "Oracle Fusion SCM", short: "SCM",
      payUrl: "https://www.techleadsit.com/direct_payment/152",
      coupons: { essential: "SCMESS26", premium: "SCMPREMIUM26" } },
    hcm: { name: "Oracle Fusion HCM", short: "HCM",
      payUrl: "https://www.techleadsit.com/direct_payment/154",
      coupons: { essential: "HCMESS26", premium: "HCMPREMIUM26" } },
    fin: { name: "Oracle Fusion Financials", short: "Financials",
      payUrl: "https://www.techleadsit.com/direct_payment/155",
      coupons: { essential: "FINESS26", premium: "FINPREMIUM26" } },
    tech: { name: "Oracle Fusion Tech + OIC", short: "Tech + OIC",
      payUrl: "https://www.techleadsit.com/direct_payment/156",
      coupons: { essential: "TECHESS26", premium: "TECHPREMIUM26" } },
    mfg: { name: "Oracle Fusion Manufacturing", short: "Manufacturing",
      razorpay: {
        essential: { gst: "MFG-P-10-IN", nogst: "mfg-p-40-n-in" },
        premium: { gst: "mfg-p-in", nogst: "mfg-in-n-in" }
      } },
    ppm: { name: "Oracle Fusion PPM", short: "PPM",
      razorpay: {
        essential: { gst: "PPM-IN-40", nogst: "PPM-N-IN-40" },
        premium: { gst: "PPM-IN-30", nogst: "PPM-N-IN-30" }
      } },
    wms: { name: "Oracle WMS", short: "WMS", videoOnly: true,
      payUrl: "https://www.techleadsit.com/direct_payment/158",
      coupons: { essential: "WMSESS26", premium: "WMSPREMIUM26" } },
    // Enquiry only: no payment route yet.
    otm: { name: "Oracle OTM", short: "OTM", enquiryOnly: true, videoOnly: true }
  })
});
