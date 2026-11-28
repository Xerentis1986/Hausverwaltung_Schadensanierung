/**
 * TinyMCE-Initialisierung für Website-Seiten (CMS)
 */
(function () {
  const textarea = document.getElementById('cms-content-html');
  if (!textarea || typeof tinymce === 'undefined') return;

  const uploadUrl = 'media_api.php?action=upload';

  function escAttr(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/</g, '&lt;');
  }

  function openMediaPicker(onSelect) {
    if (typeof WebsiteMediaPicker === 'undefined') {
      alert('Medien-Picker nicht geladen.');
      return;
    }
    WebsiteMediaPicker.open({
      title: 'Bild auswählen',
      mode: 'single',
      onSelect(item) {
        onSelect(item);
      },
    });
  }

  tinymce.init({
    selector: '#cms-content-html',
    language: 'de',
    language_url: 'https://cdn.jsdelivr.net/npm/tinymce-i18n@24.12.9/langs7/de.js',
    height: 520,
    menubar: 'file edit view insert format tools table',
    plugins: [
      'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview',
      'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
      'insertdatetime', 'table', 'wordcount',
    ],
    toolbar:
      'undo redo | blocks | bold italic underline strikethrough | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image medialibrary | table | removeformat | code fullscreen',
    block_formats: 'Absatz=p; Überschrift 2=h2; Überschrift 3=h3; Überschrift 4=h4',
    relative_urls: false,
    remove_script_host: false,
    convert_urls: false,
    branding: false,
    promotion: false,
    license_key: 'gpl',
    content_style: 'body { font-family: Manrope, system-ui, sans-serif; font-size: 16px; line-height: 1.6; }',
    setup(editor) {
      editor.ui.registry.addButton('medialibrary', {
        text: 'Medien',
        tooltip: 'Bild aus Medienbibliothek einfügen',
        onAction() {
          openMediaPicker((item) => {
            const alt = escAttr(item.alt_text || item.title || '');
            editor.insertContent(`<img src="${escAttr(item.public_url)}" alt="${alt}" />`);
          });
        },
      });
    },
    images_upload_handler(blobInfo, progress) {
      return new Promise((resolve, reject) => {
        const formData = new FormData();
        formData.append('file', blobInfo.blob(), blobInfo.filename());
        formData.append('action', 'upload');
        const xhr = new XMLHttpRequest();
        xhr.open('POST', uploadUrl);
        xhr.withCredentials = true;
        xhr.upload.onprogress = (e) => {
          if (e.lengthComputable) progress((e.loaded / e.total) * 100);
        };
        xhr.onload = () => {
          let json;
          try {
            json = JSON.parse(xhr.responseText);
          } catch (e) {
            reject('Ungültige Server-Antwort');
            return;
          }
          if (xhr.status >= 400 || !json.ok) {
            reject(json.message || 'Upload fehlgeschlagen');
            return;
          }
          resolve(json.location || (json.media && json.media.public_url) || '');
        };
        xhr.onerror = () => reject('Netzwerkfehler beim Upload');
        xhr.send(formData);
      });
    },
    file_picker_callback(callback, value, meta) {
      if (meta.filetype !== 'image') return;
      openMediaPicker((item) => {
        callback(item.public_url, { alt: item.alt_text || item.title || '' });
      });
    },
  });

  const form = textarea.closest('form');
  if (form) {
    form.addEventListener('submit', () => {
      if (tinymce.get('cms-content-html')) {
        tinymce.get('cms-content-html').save();
      }
    });
  }
})();
