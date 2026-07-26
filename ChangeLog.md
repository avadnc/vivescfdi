# CHANGELOG MODULE VIVESCFDI FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.0.1

- Clear `vivescfdi_*` stamp extrafields when cloning an invoice (`createFrom` hook + `BILL_CREATE` trigger), same problem as cfdixml UUID carry-over.
- Also clear on credit note / replacement invoice creation.
- Persist wipe via `insertExtraFields()` only (not `Facture::update`) to avoid FK error on `fk_facture_source = 0`.

## 1.0

Initial version
