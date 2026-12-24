# LexChain Release 1.0 — Dependency provenance

## Runtime dependency inventory

The public-preview repository has one vendored third-party PHP library:

| Component | Version | Upstream | Licence |
|---|---:|---|---|
| PHPMailer | 7.5.0 | https://github.com/PHPMailer/PHPMailer/tree/v7.5.0 | GNU LGPL 2.1 |

The application loads only the PHPMailer `Exception.php`, `PHPMailer.php` and `SMTP.php` source files for optional email notification. The upstream licence text is retained at `app/PHPMailer/LICENSE`.

## Verification performed

On 24 December 2026, the three vendored PHP source files were fetched from the LexChain development branch and compared byte-for-byte with the corresponding files under the official upstream `v7.5.0` tag:

- `app/PHPMailer/Exception.php` ↔ `src/Exception.php`: exact match.
- `app/PHPMailer/PHPMailer.php` ↔ `src/PHPMailer.php`: exact match.
- `app/PHPMailer/SMTP.php` ↔ `src/SMTP.php`: exact match.
- `app/PHPMailer/VERSION` reports `7.5.0`, matching the upstream tag's `VERSION` file.
- `app/PHPMailer/LICENSE` contains the GNU Lesser General Public License, version 2.1.

This verifies correspondence to the named upstream tag. It is not a cryptographic attestation of the upstream release, a software-composition analysis, or a guarantee that the upstream project or its release infrastructure was uncompromised.

## Dependency management

PHPMailer is vendored directly; there is no Composer manifest or lockfile in this repository. Do not introduce an unpinned dependency update. Any future update must:

1. Select a specific upstream release tag.
2. Compare every retained source file against that exact tag.
3. Review upstream release notes and applicable security advisories.
4. Preserve the applicable licence and notices.
5. Run the full test suite and inspect the resulting diff.
6. Record the tag, source paths, verification date and review outcome here.

## Scope and operational restriction

PHPMailer is used only for the dormant form-notification path. Public submissions remain disabled by default. Do not configure SMTP credentials or activate collection as part of dependency maintenance. Production deployment and form activation require their separate release approvals.
