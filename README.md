# Shipping Invoice Comparison Tool

A PHP and JavaScript module for comparing shipping invoices with internal
shipment records, investigating cost discrepancies, and managing claims
with transport providers.

> **Repository scope:** This is an anonymized source-code showcase of a
> module developed for an existing internal business application. It
> depends on services, database structures, and components from that
> application and cannot run independently as provided.

## Project overview

Shipping costs calculated when an order is dispatched can differ from
the amounts eventually invoiced by the carrier. Investigating those
differences requires comparing prices alongside shipment details such
as weight, dimensions, volume, and parcel counts.

This module brings that information into one interface. It extracts
shipment data from supported invoice PDFs, matches shipments with
internal records, and presents comparisons that help users identify
cases requiring further investigation.

The workflow also includes manually composed carrier claims and a
history of previous submission attempts.

## Main features

### Invoice processing and shipment matching

- Upload and preview a shipping invoice in PDF format.
- Extract text while preserving the document's layout.
- Identify supported invoice formats and extract tracking numbers
  using carrier-specific parsing rules.
- Match extracted tracking numbers against internal shipment records.
- Retrieve shipment and order information in batches to reduce
  repeated database queries.

### Shipment comparisons

- Compare invoiced charges with previously calculated shipping costs.
- Display parcel counts, weights, dimensions, and available volume data.
- Aggregate information for shipments containing multiple parcels.
- Calculate volumetric weight through the host application's tariff
  comparison service.
- Show the fuel surcharge percentage recorded with the original
  estimate and the source of that percentage.

### Analysis interface

- Filter comparisons by price agreement and combinations of differences
  in weight, volume, and parcel counts.
- Inspect shipments containing multiple parcels.
- Sort comparisons so the largest unfavorable price differences
  appear first.
- View separate totals for favorable differences, unfavorable
  differences, and the overall balance.
- Keep the uploaded invoice available for visual inspection.

### Carrier claims

- Select a supported carrier and manually compose a claim email.
- Attach supporting documents.
- Send the message through the configured SMTP account.
- Record submission attempts and their outcome in the database.
- Review previous claims to help avoid duplicate submissions.

Claims remain a manual decision: a discrepancy can result from an
incorrect internal estimate, incomplete shipment information, or a
billing issue that needs investigation.

## Supported invoice formats

The repository contains parsers for specific invoice layouts from:

| Carrier | Implemented format |
| --- | --- |
| MRW | Detailed PDF invoices |
| TDN | Detailed PDF invoices |
| SEUR | Standard PDF invoices |
| SEUR | Detailed spreadsheet data prepared and exported to PDF |
| DHL | Detailed PDF invoices |
| Chronopost | Detailed PDF invoices |

Carrier support depends on the invoice layouts implemented in the
parsers. It does not imply support for every document format issued
by each carrier.

## Typical workflow

1. Upload a supported invoice PDF.
2. The backend extracts its text and identifies the invoice format.
3. Tracking numbers are extracted and matched with shipment records.
4. The interface displays comparisons and summary totals.
5. Use the filters and shipment details to investigate discrepancies.
6. If appropriate, compose a claim and consult the saved claims history.

## Technology and organization

The module separates backend processing, the PHP/HTML view, browser
interactions, and styling. Database access and shared application
services are supplied by the surrounding system.

| File | Responsibility |
| --- | --- |
| `controller.php` | PDF processing, carrier parsers, database matching, comparison calculations, and claims endpoints |
| `view.php` | Page structure, invoice preview, in-app guidance, comparison interface, and claims dialogs |
| `comparar_facturas.js` | Table rendering, filtering, sorting, summary calculations, and claims interactions |
| `comparar_facturas.css` | Interface layout and styling |
| `config_reclamaciones.php` | SMTP and sender configuration with placeholder credentials |

The implementation uses PHP, JavaScript, HTML, CSS, and SQL, together
with external tools and services provided by the original environment.

## Integration requirements

The original application supplies dependencies that are not included
in this repository:

- Application bootstrap, routing, shared components, and session helpers.
- Database access utilities and existing shipment and order records.
- Helpers for normalizing stored carrier API request data.
- The `ComparadorTarifas` service used for volumetric-weight calculations.
- PHPMailer and the surrounding Composer environment.

The server-side processing also uses:

- PHP with multibyte string support, sessions, and file uploads.
- Poppler's `pdftotext` for PDF text extraction.
- `qpdf` for the PDF decryption attempt.
- A MySQL-compatible database.
- SMTP configuration for claim emails.

These integration points explain how the module fits into its original
environment. The repository does not include a standalone installation
or the complete host application.

## Comparison rules and limitations

- The current implementation adds 21% to extracted invoice amounts
  before comparing them with the stored estimates, following the
  assumptions of the original workflow.
- A price is classified as matching when the absolute difference is
  less than 6% of the adjusted invoice amount.
- Price differences are calculated as estimated cost minus invoiced
  cost. Positive values indicate a lower charge than expected;
  negative values indicate a higher charge.
- Shipments that cannot be matched with internal records do not appear
  in the automatic comparison table.
- Shipments with an internal estimated price of zero are excluded
  from the overall financial balance.
- PDF processing relies on extractable text; OCR is not implemented.
- Changes to carrier invoice layouts can require parser updates.
  The in-app documentation also notes occasional DHL extraction misses.
- Charges for one shipment split across multiple invoices are not
  reconciled together.

These rules reflect the original business workflow and should be
reviewed before adapting the module to another environment.

## What this project demonstrates

- Converting a business process into a practical software workflow.
- Parsing and normalizing semi-structured document data.
- Combining invoice information with relational database records.
- Presenting discrepancies through an interactive web interface.
- Integrating an existing application with PDF utilities and SMTP.
- Documenting assumptions and handling incomplete operational data.

## License

This project's original code is licensed under the [MIT License](LICENSE).
External dependencies remain subject to their respective licenses.
