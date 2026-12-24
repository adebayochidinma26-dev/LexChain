# LexChain Release 1.0 — Public Preview Release Gates

This release is a public-facing concept preview. It is not approval to collect personal information or launch the proposed platform.

## Gates before public promotion

- Review the public-facing copy and illustrative examples for accuracy and clear pre-launch labelling.
- Confirm the legal entity responsible for the website, its registered address and a monitored contact channel.
- Confirm the applicable privacy framework, purposes and lawful bases for each proposed form.
- Confirm actual hosting, CDN, email and other processors; processing locations; transfer safeguards; retention; deletion and access procedures.
- Publish a final privacy notice and terms reviewed against the actual operating arrangement.
- Establish a monitored security-reporting contact and publish a valid `security.txt`.
- Verify the domain, DNS records, TLS certificates, canonical host and all subdomains before enabling HSTS or importing any DNS configuration.
- Review all jurisdictional material against current primary sources before presenting it as factual regulatory information.
- Complete mobile, desktop, keyboard, screen-reader, contrast and form usability checks.

## Gates before enabling form submissions

The private server configuration must not set `public_submissions_enabled` to `true` until all public-promotion gates above are complete.

Before activation:

1. Configure a private data directory outside the public document root.
2. Configure a monitored recipient and verified SMTP credentials.
3. Generate and securely back up the encryption key.
4. Set restrictive ownership and permissions on the private directory and files.
5. Confirm retention and deletion schedules, including notification mailbox handling.
6. Test valid submissions, invalid inputs, abuse controls, encryption, email delivery, failure handling and deletion.
7. Update `Leads::NOTICE` to the approved privacy-notice version.
8. Obtain explicit approval to enable collection.

## Deployment controls

- Develop and test on `release/1.0-foundation`.
- Do not configure automatic deployment from this branch.
- Do not merge to `main` or deploy to production without separate approval.
- Inspect the target hosting environment and existing services before deployment.
- Keep this project isolated from unrelated applications, credentials, private networks and data stores.
- Do not import DNS records from this repository; none are supplied in this release.

## Current status

The public submission endpoint is disabled by default and returns HTTP 503 without storing form data. Legal operator details, privacy contact, production hosting configuration, DNS and security-reporting contact remain unconfirmed and must be completed before collection or production deployment.
