# Baseline — vivescfdi Fase 0 (2026-07-25)

## Scaffold ModuleBuilder

| Pieza | Estado |
|-------|--------|
| `core/modules/modVivesCfdi.class.php` | ✅ numero **9140202**, rights_class `vivescfdi` |
| `admin/setup.php`, `about.php` | ✅ plantilla genérica (sin constantes CFDI Cloud aún) |
| `langs/en_US` | ✅ mínimo ModuleBuilder |
| `langs/es_MX` | ⬜ crear en Fase 3 |
| `class/*` negocio | ⬜ Fase 1–2 |
| hooks `invoicecard` | ⬜ off en descriptor |
| extrafields facture | ⬜ Fase 3 |
| PHPUnit unit | ⬜ Fase 1–2 |

## Contrato API (fuente: `vivescloud` CfdiCloudApi stub)

| Endpoint | Path |
|----------|------|
| health | `GET /api/v1/cfdi/health` |
| preview | `POST /api/v1/cfdi/preview` |
| stamp | `POST /api/v1/cfdi/stamp` |

**Payload real del stub** (issuer al **top-level**, no solo dentro de `document`):

- `document` (object, required)
- `issuer` (object, required)
- `lines` (array, required, ≥1)
- `receiver`, `totals`, `meta` (recomendados por el connector)

Líneas: el stub suma `amount`/`importe` y taxes `amount`/`importe` para totals.

## Demo Hestia

| Check | Resultado |
|-------|-----------|
| `https://demo-cfdi.vivescloud.com/api/v1/cfdi/health` | **pending** — SSL/host no confiable o no desplegado (2026-07-25) |
| Fixtures locales | ✅ `test/fixtures/*.json` alineados al stub |

Seguir unit tests con fixtures. Integration E2E cuando demo esté up (Fase 6).

## Gaps vs spec V1

1. Setup sin `VIVESCFDI_API_*`
2. Sin client/mapper/service
3. Sin botones en factura
4. Sin es_MX langs de producto
5. Stub `validateDocumentPayload` exige `issuer` top-level (spec §3.2 se alinea en fixtures)
