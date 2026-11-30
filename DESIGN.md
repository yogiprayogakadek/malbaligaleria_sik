---
name: "SIK Mal Bali Galeria"
description: "Swiss Architectural Operations design system for Mal Bali Galeria permit management, applicant workflows, gate verification, and official A4 permit certificates."
colors:
  primary: "#3b82f6"
  primary-active: "#2563eb"
  primary-ink: "#1d4ed8"
  primary-tint: "#eff6ff"
  primary-border: "#bfdbfe"
  canvas: "#f1f5f9"
  surface: "#ffffff"
  surface-subtle: "#f8fafc"
  text-primary: "#0f172a"
  text-secondary: "#475569"
  text-muted: "#64748b"
  border-control: "#64748b"
  border: "#cbd5e1"
  border-subtle: "#e2e8f0"
  success: "#15803d"
  success-bg: "#f0fdf4"
  success-border: "#bbf7d0"
  warning: "#92400e"
  warning-bg: "#fef3c7"
  warning-border: "#fde68a"
  danger: "#b91c1c"
  danger-bg: "#fef2f2"
  danger-border: "#fecaca"
typography:
  display:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.5rem"
    fontWeight: 800
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  headline:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 700
    lineHeight: 1.35
    letterSpacing: "-0.01em"
  body:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.6
    letterSpacing: "0em"
  label:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.4
    letterSpacing: "0em"
  mono:
    fontFamily: "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.4
rounded:
  sm: "8px"
  md: "12px"
  lg: "16px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "24px"
  2xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.primary-active}"
    textColor: "{colors.surface}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "0 20px"
    height: "44px"
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.text-primary}"
    borderColor: "{colors.border-control}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "0 18px"
    height: "44px"
  input-field:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.text-primary}"
    borderColor: "{colors.border-control}"
    typography: "{typography.body}"
    rounded: "{rounded.sm}"
    padding: "0 12px"
    height: "44px"
  card:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.text-primary}"
    borderColor: "{colors.border-subtle}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "20px"
---

# Design System: SIK Mal Bali Galeria

## Overview

**Creative North Star: "Swiss Architectural Operations"**

SIK serves as the permit operations backbone of Mal Bali Galeria across loading docks, contractor renovations, mall events, deposit accounting, and gate security. The interface uses a calm architectural frame: a cool slate outer shell (`#f1f5f9`) holding an inset white workspace sheet (`#ffffff`) with crisp `1px` borders, tabular numerals, explicit state badges, and one clear primary action per screen.

Dial: ENERGY 1 / RHYTHM 2 / MOTION 1

## Verified Color & Contrast Architecture

Every color pairing is verified against WCAG 2.2 AA (4.5:1 normal text, 3.0:1 large text and interactive non-text boundaries):

- **Primary Text on White (`#0f172a` on `#ffffff`):** 17.85:1 (PASS)
- **Primary Text on Slate Canvas (`#0f172a` on `#f1f5f9`):** 16.30:1 (PASS)
- **Secondary Text on White (`#475569` on `#ffffff`):** 7.58:1 (PASS)
- **Muted Metadata & Control Borders (`#64748b` on `#ffffff`):** 4.76:1 (PASS for both text and WCAG 1.4.11 3:1 control boundaries)
- **White Label on Action Blue (`#ffffff` on `#2563eb`):** 5.17:1 (PASS)
- **Active Navigation (`#1d4ed8` on `#eff6ff`):** 6.16:1 (PASS)
- **Approved / Valid Badge (`#15803d` on `#f0fdf4`):** 4.79:1 (PASS)
- **Pending / Warning Badge (`#92400e` on `#fef3c7`):** 6.37:1 (PASS)
- **Danger / Rejected Badge (`#b91c1c` on `#fef2f2`):** 5.91:1 (PASS)

## Typography & Scale

- **Single Sans Family:** `Inter` with system sans fallbacks across headings, labels, forms, and tables. No decorative display fonts and no kicker/eyebrow labels parked above headings.
- **Minimum Readable Floor:** `0.75rem` (`12px`) for compact table headers and metadata; `0.875rem` (`14px`) for standard body and inputs; fixed `rem` scale so browser text zoom to 200% reflows cleanly.
- **Functional Monospace & Tabular Data:** Permit numbers (`MBG/SIK/...`), letter verification codes (`AB7K-9M2Q`), SLA timers, and document SHA-256 digests use `ui-monospace` and `font-variant-numeric: tabular-nums`.

## Structural Layout Patterns

1. **Inset Workspace Frame (Admin & Validator):** Open `248px` grouped sidebar on `#f1f5f9` at wide desktop widths (`>= 1200px`, collapsible to `72px` icon rail with `localStorage` persistence), framing a flat `#ffffff` workspace container (`1px solid #e2e8f0`).
2. **Operational Triage Strip & Data Ledger:** Proportional `2fr 1fr 1fr` triage strip highlighting actionable items and SLA breaches above a `@container`-aware ledger table that reflows into vertical task cards below `720px`.
3. **Two-Column Split Inspector (Permit Review):** `65%` record, watermarked document cards, worker list, and timeline on the left; `35%` sticky workflow stepper, deposit summary, and decision form on the right. On mobile, sections organize into tabs with a sticky bottom decision dock.
4. **End-to-End Applicant Lifecycle Hub:** 2-column stepped submission sheet with a sticky requirements and auto-draft rail, one-click private link receipt on submission, 4-step live status progress bar, priority action card for deposit payment or field revisions, and a pocket-ready **Digital Gate Pass** once approved.
5. **Split Staff Login with Real Mall Photography:** Clean white login workspace paired with Mal Bali Galeria's twilight exterior photography (`desktop.png` and `portrait.png`) using a dark slate scrim (`rgba(15, 23, 42, 0.84)`) for operational hours context.
6. **Outdoor Gate QR Scanner:** High-contrast `#0f172a` camera viewfinder with shift officer bar, manual letter-code input, and a docked white bottom sheet with `48px` check-in/out and photo-evidence actions.
7. **Executive Swiss Corporate A4 Documents:** DomPDF-safe table layouts with Mal Bali Galeria letterhead, boxed dark-slate `Kode Surat` badge, 2-column validity strip, structured data tables, subtle `5%` emblem watermark, and a dual-QR cryptographic verification block.

## Elevation, Borders & Motion

- **Flat by Default:** Cards, tables, inputs, and buttons cast no drop shadows at rest. Only transient popovers, dropdowns, and `<dialog>` modals use `0 12px 28px rgba(15, 23, 42, 0.10)`.
- **Uniform 1px Borders:** Never apply thick colored `border-left` stripes (`> 1px`) to cards or alerts. State is conveyed via `1px` semantic borders, subtle surface tint, icon, and plain-language label.
- **Restrained Motion (MOTION 1):** `150ms` to `200ms` transitions for hover, focus, and sheet disclosure, fully disabled under `prefers-reduced-motion: reduce`.
