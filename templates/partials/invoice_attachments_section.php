<?php
/**
 * Anhänge an einer Rechnung (Upload / Liste)
 *
 * Erwartet: $invoiceId (int), $invoiceAttachments (array), optional $invoiceAttachmentMessage (string)
 */
$invoiceId = (int) ($invoiceId ?? 0);
$invoiceAttachments = $invoiceAttachments ?? [];
$invoiceAttachmentMessage = $invoiceAttachmentMessage ?? '';
?>
<div class="detail-card full-width" id="invoice-attachments" style="margin-top: 20px;">
    <h3>Anhänge</h3>
    <p class="hint">Beliebige Dateiformate (z.&nbsp;B. PDF, Excel, Word, Bilder, ZIP). PDF- und Bild-Dateien werden beim Rechnungs-PDF automatisch mit angehängt. Max. <?php echo htmlspecialchars(InvoiceAttachments::formatBytes(104857600)); ?> pro Datei.</p>

    <?php if ($invoiceAttachmentMessage !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($invoiceAttachmentMessage); ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" style="margin-bottom: 1rem;">
        <input type="hidden" name="action" value="upload_invoice_attachment">
        <div class="form-row">
            <div class="form-group">
                <label for="invoice_attachment_file">Datei</label>
                <input type="file" id="invoice_attachment_file" name="attachment" required>
            </div>
            <div class="form-group">
                <label for="invoice_attachment_desc">Beschreibung (optional)</label>
                <input type="text" id="invoice_attachment_desc" name="attachment_description" maxlength="500" placeholder="z. B. Lieferschein, Messprotokoll …">
            </div>
        </div>
        <button type="submit" class="btn btn-secondary">Anhang hochladen</button>
    </form>

    <?php if (empty($invoiceAttachments)): ?>
        <p>Noch keine Anhänge.</p>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Dateiname</th>
                    <th>Beschreibung</th>
                    <th>Größe</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoiceAttachments as $att): ?>
                    <tr>
                        <td><?php echo !empty($att['uploaded_at']) ? date('d.m.Y H:i', strtotime((string) $att['uploaded_at'])) : '—'; ?></td>
                        <td>
                            <a href="attachment_download.php?id=<?php echo (int) $att['id']; ?>">
                                <?php echo htmlspecialchars((string) ($att['original_filename'] ?? '—')); ?>
                            </a>
                        </td>
                        <td><?php echo htmlspecialchars((string) ($att['description'] ?? '—')); ?></td>
                        <td><?php echo htmlspecialchars(InvoiceAttachments::formatBytes($att['file_size'] ?? 0)); ?></td>
                        <td>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Anhang wirklich löschen?');">
                                <input type="hidden" name="action" value="delete_invoice_attachment">
                                <input type="hidden" name="attachment_id" value="<?php echo (int) $att['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger" title="Löschen">×</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
