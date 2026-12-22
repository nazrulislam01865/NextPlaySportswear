#!/usr/bin/env bash
# Run only from a fresh source package with no application .env present.
set -euo pipefail
cd "$(dirname "$0")/.."
shopt -s nullglob
for env_file in .env .env.*; do
    if [[ "$env_file" != .env.example && ( -e "$env_file" || -L "$env_file" ) ]]; then
        echo 'Use a fresh extract without a local application .env; do not remove the .env of an existing installation.' >&2
        exit 2
    fi
done
umask 077
test -f vendor/autoload.php || { echo 'Install the locked Composer dependencies with composer install first.' >&2; exit 2; }
export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DATABASE_URL=
export SESSION_DRIVER=array CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync
export FLOWTRACK_INTEGRATION_ENABLED=false STRIPE_ENABLED=false TRANSACTIONAL_EMAIL_ENABLED=false STOREFRONT_CHECKOUT_ENABLED=true
unset STRIPE_SECRET_KEY STRIPE_PUBLISHABLE_KEY STRIPE_WEBHOOK_SECRET FLOWTRACK_INTEGRATION_TOKEN
filter='PrivateCommerceResponseTest|AdminRoutePermissionCoverageTest|CustomerPrivacyBoundaryTest|StripeHostedCheckoutBoundaryTest|AccountPasswordVisibilityTest|CustomerEmailVerificationTest|PreRegistrationEmailCodeTest|RegistrationFinalPasswordAndThrottleTest|RegistrationOtpRateLimitTest|CustomerRememberMeTest|SecurityPreflightTest|AdminRbacSecurityRegressionTest|AdminUserSecurityTest|CustomerPasswordResetTest|NewsletterConsentPrivacyTest|OrderArtworkPreviewTest|OrderManagementTest|ArtworkApprovalWorkflowTest|GuestBulkQuoteJourneyTest|CheckoutOrderMoneyFlowTest|CheckoutTemporarilyDisabledTest|StripeCheckoutContentSecurityPolicyTest|StripePaymentArchitectureTest|StripeRefundAndInstallmentPhase45Test|PaymentOperationalAssurancePhase6Test|FlowTrackDiagnosticPrivacyTest'
php vendor/bin/phpunit --filter "$filter" "$@"
python3 deploy/nginx/check-static-storage-policy.py
