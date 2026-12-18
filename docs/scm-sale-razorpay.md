# SCM sale checkout

On a test site with Razorpay configured, PPM, Manufacturing and Full Stack open their course checkout directly. The checkout collects contact and Indian billing details plus the selected access period. It saves those answers and the original attribution in the Conversion Bridge self-paced inbox and then opens Razorpay. WordPress SMS verification is skipped for this checkout enquiry and the contact is saved as unverified. A lead receipt does not mean a payment was made.

## Pricing

The [checkout pricing JSON](scm-sale-checkout-pricing.json) is the source for the 3- and 5-month base prices displayed on checkout. The amounts are INR paise before GST. The sale landing page does not render a duration selector. The payment backend must apply the confirmed GST treatment and display the total before creating a real charge.

## Set up a test site

Install and activate this plugin on a separate WordPress site. Use a local installation or an HTTPS staging site, with its own database and no production notification credentials. If WordPress has not been told it is a test site, set `WP_ENVIRONMENT_TYPE` to `local` or `staging` in that site's WordPress configuration. Test checkout is disabled on production. No controller sends a WordPress SMS for this checkout.

The 3-month Indian billing total is ₹14,158.82 and the 5-month total is ₹16,518.82. Both include 18% GST. Other billing countries are outside this test flow. A successful test verifies the provider's signature and checks the captured INR amount. It does not activate enrolment or write payment status to TeleCRM.

### Add the test keys in WordPress

On a non-production site, open **Landing Page Settings → Razorpay Test Settings**. Paste the Test Key ID and Test Key Secret into the two fields and select **Save and connect**. This verifies read-only access to Razorpay Orders before WordPress saves the encrypted secret. **Check saved connection** verifies access again without creating a payment. A saved WordPress key pair takes precedence over keys supplied through the local server environment.

On another computer, open the same HTTPS staging site and use its checkout pages. A localhost URL only works on the computer running that preview. Do not use live keys in the test settings.

On a second local installation, add the test keys in its own WordPress settings. The plugin does not ship with credentials. If you prefer server configuration, use `TEST_RAZORPAY_KEY_ID` and `TEST_RAZORPAY_SECRET_KEY` in the server environment.

Open `/oracle-fusion-scm-sale` and select Full Stack, PPM, or Manufacturing. Use synthetic contact details and Razorpay test payment details. Verify that checkout displays the GST-inclusive total and that a captured test payment confirms successfully.
