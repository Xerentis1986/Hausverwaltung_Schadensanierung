<?php
/**
 * Einheitliches Master-Layout für HTML-Belegdrucke.
 */

function sendPrintPageNoCacheHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function printMasterLayoutStyles(): string
{
    return <<<CSS
@page { margin: 15mm; size: A4; }
* { box-sizing: border-box; }
body {
    margin: 0;
    padding: 0;
    background: #fff;
    color: #1e1e1e;
    font-family: Arial, "Helvetica Neue", Helvetica, sans-serif;
}
.pdf24_02 {
    width: 49.58333em;
    min-height: 70.08334em;
    margin: 20px auto;
    background: #fff;
    box-shadow: 0 0 5px rgba(0,0,0,0.3);
}
.print-page-inner {
    padding: 15mm;
    min-height: calc(70.08334em - 30mm);
    position: relative;
}
:root {
    --ref-gap-xs: 2mm;
    --ref-gap-sm: 4mm;
    --ref-gap-md: 6mm;
    --ref-gap-lg: 10mm;
}
.print-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14mm;
    margin-bottom: 8mm;
}
.print-company-info {
    text-align: right;
    font-size: 8.5pt;
    line-height: 1.45;
    color: #505050;
}
.print-company-info h2 {
    margin: 0 0 2mm 0;
    font-size: 10pt;
    color: #1e1e1e;
}
.print-customer-block {
    margin-bottom: 7mm;
    font-size: 9pt;
    line-height: 1.45;
    min-height: 22mm;
    width: 88mm;
}
.print-customer-company {
    font-weight: 700;
    font-size: 9.5pt;
    color: #1e1e1e;
}
.print-doc-title-prefix,
.print-doc-title-suffix {
    margin: 0 0 2mm 0;
    font-size: 10pt;
    line-height: 1.2;
    color: #646464;
    letter-spacing: 0.02em;
}
.print-doc-title {
    margin: 0 0 4mm 0;
    font-size: 17pt;
    line-height: 1.1;
    letter-spacing: 0.01em;
    color: #1e1e1e;
}
.print-doc-subline {
    margin: -2mm 0 var(--ref-gap-sm) 0;
    font-size: 9pt;
    color: #646464;
}
.print-doc-info {
    margin-bottom: 5mm;
    font-size: 8.5pt;
    line-height: 1.45;
    color: #646464;
}
.print-items-table {
    width: 100%;
    border-collapse: collapse;
    margin: 5mm 0;
    table-layout: fixed;
}
.print-items-table th {
    padding: 2.2mm;
    font-size: 8pt;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #232323;
    background: #f0f0f0;
    border-bottom: 1px solid #cfcfcf;
}
.print-items-table td {
    padding: 2.2mm;
    font-size: 8.5pt;
    color: #1e1e1e;
    border-bottom: 1px solid #e1e1e1;
    vertical-align: top;
}
.print-number { text-align: right; }
.print-meta-grid {
    width: 100%;
    max-width: 90mm;
    margin-left: auto;
    margin-bottom: 5mm;
}
.print-meta-row {
    display: grid;
    grid-template-columns: 36mm 1fr;
    gap: 2mm;
    align-items: baseline;
    padding: 0.7mm 0;
}
.print-meta-label {
    font-size: 8pt;
    color: #787878;
}
.print-meta-value {
    font-size: 8.5pt;
    font-weight: 700;
    color: #1e1e1e;
    text-align: right;
}
.print-totals {
    width: 86mm;
    margin-left: auto;
    margin-top: 4mm;
}
.print-totals table { width: 100%; border-collapse: collapse; }
.print-totals td {
    padding: 1.4mm 0;
    font-size: 8.5pt;
}
.print-totals tr:last-child td {
    border-top: 1px solid #232323;
    padding-top: 2.2mm;
    font-weight: 700;
    font-size: 10pt;
}
.print-notes {
    margin: 5mm 0;
    font-size: 8.5pt;
    line-height: 1.45;
    color: #505050;
}
.print-footer-meta {
    margin-top: 24px;
    padding-top: 8px;
    border-top: 1px solid #ddd;
    font-size: 8pt;
    color: #666;
}
.ref-doc-shell {
    max-width: 180mm;
    margin: 0 auto;
}
.ref-right-meta {
    margin-left: auto;
    width: 90mm;
}
.no-print {
    position: fixed;
    top: 10px;
    right: 10px;
    z-index: 1000;
    background: #fff;
    padding: 10px;
    border-radius: 5px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.2);
}
.no-print button {
    padding: 8px 16px;
    margin: 0 5px;
    cursor: pointer;
}
@media print {
    .no-print { display: none !important; }
    .pdf24_02 {
        width: auto;
        min-height: auto;
        margin: 0 auto !important;
        box-shadow: none !important;
    }
    .print-page-inner {
        min-height: auto;
        padding: 0;
    }
}
CSS;
}

function printPdfLikeDocumentStyles(): string
{
    return <<<CSS
.layout-print-canvas { position: relative; min-height: 297mm; }
.pdf-head-top { text-align: center; margin-bottom: 10mm; padding-top: 2mm; }
.pdf-head-top img { max-height: 24mm; max-width: 58mm; }
.pdf-head-line { border: none; border-top: 1px solid #e6e6e6; margin: 0 0 8mm 0; }
.pdf-address-grid { display: flex; justify-content: space-between; align-items: flex-start; gap: 10mm; margin-bottom: 8mm; }
.pdf-customer { width: 58%; }
.pdf-customer .kunde-label { font-size: 8pt; font-weight: 700; color: #969696; text-transform: uppercase; margin: 0 0 2mm 0; letter-spacing: 0.04em; }
.pdf-company-wrap { width: 34%; display: flex; justify-content: flex-end; align-items: stretch; gap: 2mm; }
.pdf-company { text-align: right; color: #505050; font-size: 8pt; line-height: 1.35; }
.pdf-company .name { color: #1e1e1e; font-size: 10pt; font-weight: 700; margin-bottom: 1mm; }
.pdf-company-bar { width: 1.4mm; background: #d2d2d2; flex-shrink: 0; }
.pdf-meta-wrap { display: flex; justify-content: flex-end; margin-bottom: 6mm; }
.delivery-block { margin-top: 5mm; margin-bottom: 6mm; font-size: 9pt; }
.delivery-block .kunde-label { font-size: 8pt; font-weight: 700; color: #969696; text-transform: uppercase; margin: 0 0 2mm 0; }
.pdf-like-items thead th { background: #f0f0f0; color: #232323; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; }
.pdf-like-items tbody td { border-bottom: 1px solid #d2d2d2; }
.pdf-like-items .cell-muted { color: #6a6a6a; }
.pdf-like-group td { background: #f5f8fa; font-weight: 700; }
.pdf-like-totals table { border-collapse: collapse; width: 100%; }
.pdf-like-totals td { padding: 1.4mm 0; font-size: 8.5pt; }
.pdf-like-totals tr.line td { border-top: 1px solid #232323; padding-top: 2.2mm; font-weight: 700; font-size: 10pt; }
.totals-payment-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 8mm; margin-top: 6mm; }
.totals-payment-row .print-totals { width: 80mm; margin: 0; }
.payment-box { width: 90mm; background: #f5f5f5; border-radius: 3mm; padding: 4mm 5mm; font-size: 8pt; line-height: 1.45; }
.payment-box strong { font-size: 9pt; display: block; margin-bottom: 2mm; }
.payment-with-qr { display: flex; gap: 4mm; align-items: flex-start; }
.payment-qr { width: 22mm; height: 22mm; border: 1px solid #ccc; background: #fff; flex-shrink: 0; object-fit: contain; }
.meta-due-highlight { background: #f5f5f5; padding: 1.5mm 2mm; border-radius: 1mm; }
.meta-due-highlight .print-meta-label { font-weight: 700; color: #1e1e1e; }
CSS;
}

