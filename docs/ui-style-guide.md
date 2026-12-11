# Gudang Part — UI Style Guide

Panduan standar antarmuka **Gudang Part** (selaras dengan Portal NKRI & Final Assembly).

## 1. Design Tokens (`resources/css/app.css` `@theme`)
- **Font:** `Roboto` (self-hosted via `@fontsource/roboto` 400/500/700/900, selaras dengan Final Assembly). Angka tabel & SN menggunakan `tabular-nums`.
- **Brand (Crimson NKRI):** `brand-50` (`#FEF2F2`), `brand-100` (`#FEE2E2`), `brand-200` (`#FECACA`), `brand-600` (`#B91C1C`), `brand-700` (`#991B1B`).
  - *Aturan:* Hanya untuk aksi utama, nav/filter aktif, progress bar, dan focus ring.
- **Neutral:** `surface-page` (`#F8F9FB`), `surface-card` (`#FFFFFF`), `surface-muted` (`#F3F4F6`), `border-hairline` (`#E5E7EB`), `ink-primary` (`#111827`), `ink-secondary` (`#4B5563`), `ink-muted` (`#6B7280`).
- **8 Tahap (`stage-*`) & 3 Penanda (`marker-*`):** memakai background tint `50`, teks `700`, dan border selaras agar kontras >= 4.5:1 tetap terjaga.
- **Radius:** `rounded-control` (`12px`), `rounded-card` (`16px`), `rounded-pill` (`9999px`).
- **Type Scale:** `.text-page-title` (28/700), `.text-section-title` (18/600), `.text-card-title` (16/600), `.text-label` (13/500), `.text-body` (14/400), `.text-caption` (12/400).

## 2. Shared Blade Components (`resources/views/components/`)
Gunakan komponen bersama di bawah ini alih-alih menulis kelas utilitas mentah di halaman:
- `<x-button variant="primary|secondary|danger|ghost" size="md|sm">` (`44px` / `40px`)
- `<x-input size="md|sm">`, `<x-select size="md|sm" shape="control|pill">`, `<x-search-input size="md|sm">`
- `<x-badge kind="stage|marker|status|neutral" value="..." :dot="true|false">`
- `<x-card :hover="true|false">`, `<x-section-header title="..." tone="brand|info|success|neutral">`
- `<x-alert variant="success|warning|error|info">`
- `<x-table>`, `<x-nav-pill variant="topnav|sidebar" :active="...">`
- `<x-empty-state>`, `<x-skeleton>`, `<x-spinner>`, `<x-page-shell>`

## 3. Aturan Konsistensi
1. **Dilarang kelas warna mentah** (`slate-*`, `emerald-*`, `red-*`, dll.) dan **ukuran arbitrary** (`text-[11px]`, `px-[13px]`) di view halaman (`resources/views/{gudang,admin,layouts}/`).
2. **Tinggi kontrol:** `44px` (`md`) di halaman utama, `40px` (`sm`) di tabel/form admin yang padat.
3. **Aksesibilitas:** kontras teks >= 4.5:1, setiap elemen interaktif memiliki `focus-visible:ring-2 focus-visible:ring-brand-600/30`, dan animasi menghormati `prefers-reduced-motion`.
4. **Copywriting:** bahasa Indonesia ringkas; CTA 1–2 kata; tanpa teks pengulang judul.
5. **Tanpa Titik Status:** dilarang memakai titik-titik warna (`●`) pada chip, badge, atau kartu; gunakan border berwarna + background tint lembut.
