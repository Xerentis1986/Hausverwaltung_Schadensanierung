<?php
/**
 * Poolshop CMS-Inhalte (MasterDesk Marken-Seiten)
 *
 * Hero-Bild = featured_image (DB). Texte für Hero über data-Attribute am Root-Element.
 *
 * @return list<array<string,mixed>>
 */
declare(strict_types=1);

function poolshop_content_page_definitions(): array
{
    $img = static fn(string $file): string => poolshop_content_image_path($file);

    return [
        [
            'slug' => 'warum-masterdesk',
            'title' => 'Warum MasterDesk',
            'excerpt' => 'CRM und ERP für jede Branche – in dieser Demo am Beispiel Poolbau & Outdoor.',
            'meta_title' => 'Warum MasterDesk – CRM und ERP für Ihr Unternehmen',
            'meta_description' => 'MasterDesk Pro bildet Kunden, Angebote, Aufträge und Rechnungen in einem System ab – anpassbar an Ihre Branche.',
            'featured_image' => $img('ueber-uns-pool.png'),
            'sort_order' => 110,
            'content_html' => poolshop_content_html_warum_masterdesk($img),
        ],
        [
            'slug' => 'ueber-uns',
            'title' => 'Über uns',
            'excerpt' => 'CodeKreativ zeigt MasterDesk Pro in einer Branchen-Demo für Pool & Outdoor.',
            'meta_title' => 'Über uns – MasterDesk Demo',
            'meta_description' => 'MasterDesk Pro von CodeKreativ: CRM und ERP, hier als Demo für Poolbau, Outdoor und Technik.',
            'featured_image' => $img('ueber-uns.png'),
            'sort_order' => 120,
            'content_html' => poolshop_content_html_ueber_uns($img),
        ],
        [
            'slug' => 'leistungsspektrum',
            'title' => 'Mehr als nur Pools',
            'excerpt' => 'Fenster, Überdachungen, Zäune und kompletter Poolbau aus einer Hand.',
            'meta_title' => 'Mehr als nur Pools – Leistungen in der MasterDesk-Demo',
            'meta_description' => 'Fenster & Glas, Überdachungen & Pergolen, Zäune & Sichtschutz sowie kompletter Poolbau – als Beispielbranche in MasterDesk Pro.',
            'featured_image' => $img('leistungsspektrum-photo.png'),
            'sort_order' => 130,
            'content_html' => poolshop_content_html_leistungsspektrum($img),
        ],
        [
            'slug' => 'kontakt',
            'title' => 'Kontakt & Standort',
            'excerpt' => 'CodeKreativ e.U in Erpersdorf – Beratung zu Website, Software und MasterDesk Pro.',
            'meta_title' => 'Kontakt – MasterDesk Demo / CodeKreativ',
            'meta_description' => 'Kontakt: Schubertgasse 6c, 3435 Erpersdorf. Telefon +43 660 490 19 08, office@codekreativ.at.',
            'featured_image' => $img('standort.png'),
            'sort_order' => 140,
            'page_type' => 'contact',
            'show_contact_form' => 1,
            'content_html' => poolshop_content_html_kontakt_standort($img),
        ],
    ];
}

function poolshop_content_image_path(string $file): string
{
    return 'uploads/website/poolshop-content/' . ltrim($file, '/');
}

/**
 * @param array{kicker?:string,title?:string,lead?:string,skip_hero?:bool} $hero
 */
function poolshop_brand_page_open(array $hero): string
{
    $attrs = [
        'class' => 'pl-brand-page',
        'data-hero-kicker' => (string) ($hero['kicker'] ?? ''),
        'data-hero-title' => (string) ($hero['title'] ?? ''),
        'data-hero-lead' => (string) ($hero['lead'] ?? ''),
    ];
    if (!empty($hero['skip_hero'])) {
        $attrs['data-skip-hero'] = '1';
    }
    $parts = [];
    foreach ($attrs as $k => $v) {
        if ($v === '') {
            continue;
        }
        $parts[] = $k . '="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"';
    }

    return '<div ' . implode(' ', $parts) . '>';
}

/** @param callable(string): string $img */
function poolshop_content_html_warum_masterdesk(callable $img): string
{
    return poolshop_brand_page_open([
        'kicker' => 'Warum MasterDesk',
        'title' => 'Warum MasterDesk',
        'lead' => 'Ein CRM- und ERP-System für jede Branche – in dieser Demo am Beispiel Poolbau.',
        'skip_hero' => true,
    ]) . '
  <section class="pl-brand-why-panel" aria-labelledby="pl-why-title">
    <div class="pl-brand-why-panel__photo" aria-hidden="true">
      <img src="' . $img('ueber-uns-pool.png') . '" alt="" loading="lazy" width="1024" height="683">
    </div>
    <div class="pl-wrap pl-brand-why-panel__inner">
      <img class="pl-brand-why-panel__logo" src="images/masterdesk-logo.svg" alt="MasterDesk" width="120" height="40" loading="lazy" decoding="async">
      <div class="pl-brand-why-panel__copy">
        <h2 class="pl-brand-why-panel__title" id="pl-why-title">
          <span class="pl-brand-why-panel__why">Warum?</span>
          <span class="pl-brand-why-panel__brand">MasterDesk</span>
        </h2>
        <p class="pl-brand-why-panel__intro">
          <strong>MasterDesk Pro</strong> von CodeKreativ bündelt Kunden, Angebote, Aufträge und Rechnungen in einem System.
          Die Abläufe lassen sich an Ihre Branche anpassen – diese Demo zeigt das am Beispiel Poolbau und Outdoor.
        </p>
        <div class="pl-brand-why-grid">
          <article class="pl-brand-why-chip">
            <span class="pl-brand-why-chip__icon material-symbols-outlined" aria-hidden="true">water</span>
            <p>Freude am Wasser und Badespaß</p>
          </article>
          <article class="pl-brand-why-chip">
            <span class="pl-brand-why-chip__icon material-symbols-outlined" aria-hidden="true">favorite</span>
            <p>Familienzeit &amp; Lebensqualität</p>
          </article>
          <article class="pl-brand-why-chip">
            <span class="pl-brand-why-chip__icon material-symbols-outlined" aria-hidden="true">handyman</span>
            <p>Fleiß, Präzision &amp; Verlässlichkeit</p>
          </article>
          <article class="pl-brand-why-chip">
            <span class="pl-brand-why-chip__icon material-symbols-outlined" aria-hidden="true">groups</span>
            <p>Leidenschaft für jedes Projekt</p>
          </article>
        </div>
      </div>
    </div>
  </section>
</div>';
}

/** @param callable(string): string $img */
function poolshop_content_html_ueber_uns(callable $img): string
{
    return poolshop_brand_page_open([
        'kicker' => 'Über uns',
        'title' => 'Pool & Outdoor · Fenster & Alu',
        'lead' => 'MasterDesk Pro verbindet CRM, ERP und Webshop – hier als Demo für Poolbau, Outdoor und Technik.',
    ]) . '
  <section class="pl-brand-section pl-section-surface">
    <div class="pl-wrap">
      <header class="pl-section-head">
        <h2 class="pl-section-title">Zwei Welten – ein Anspruch</h2>
        <div class="pl-section-head__rule" aria-hidden="true"></div>
      </header>
      <div class="pl-brand-cards pl-brand-cards--2">
        <article class="pl-brand-card pl-brand-card--highlight">
          <h3>Pool &amp; Outdoor</h3>
          <p>Komplettsets, Styroporbecken, Abdeckungen, Zubehör und individuelle Poolprojekte – von der Planung bis zur Übergabe.</p>
        </article>
        <article class="pl-brand-card pl-brand-card--highlight">
          <h3>Fenster &amp; Alu</h3>
          <p>Moderne Fenster- und Aluminiumlösungen ergänzen unsere Outdoor-Kompetenz – für ein stimmiges Gesamtbild Ihres Zuhauses.</p>
        </article>
      </div>
    </div>
  </section>
  <section class="pl-brand-story-panel" aria-labelledby="pl-story-title">
    <div class="pl-brand-story-panel__photo" aria-hidden="true">
      <img src="' . $img('ueber-uns-pool.png') . '" alt="" loading="lazy" width="1600" height="900">
    </div>
    <div class="pl-wrap pl-brand-story-panel__inner">
      <img class="pl-brand-story-panel__logo" src="images/masterdesk-logo.svg" alt="MasterDesk" width="120" height="40" loading="lazy" decoding="async">
      <div class="pl-brand-story-panel__copy">
        <h2 class="pl-brand-story-panel__title" id="pl-story-title">
          Die Idee hinter <span class="pl-brand-story-panel__brand">MasterDesk</span>
        </h2>
        <p class="pl-brand-story-panel__tagline">Entwickelt von <strong>CodeKreativ</strong> – Software für den Unternehmensalltag.</p>
        <p class="pl-brand-story-panel__mission">Ein System, viele Branchen: <strong>anpassbar an Ihre Abläufe</strong>.</p>
        <div class="pl-brand-story-boxes">
          <article class="pl-brand-story-box">
            <span class="pl-brand-story-box__icon" aria-hidden="true">
              <span class="material-symbols-outlined">pool</span>
            </span>
            <div class="pl-brand-story-box__body">
              <h3>Der Poolbau-Profi</h3>
              <p>Über <strong>15 Jahre</strong> Erfahrung im Poolbau und in der Montage. Sorgt für präzise, meisterhafte Umsetzung direkt im Wasser.</p>
            </div>
          </article>
          <article class="pl-brand-story-box">
            <span class="pl-brand-story-box__icon" aria-hidden="true">
              <span class="material-symbols-outlined">engineering</span>
            </span>
            <div class="pl-brand-story-box__body">
              <h3>Der Technik-Experte</h3>
              <p>Über <strong>25 Jahre</strong> Erfahrung in Fenster-, Aluminium- und Elektrotechnik. Ergänzt vielseitige Praxis und technisches Know-how.</p>
            </div>
          </article>
        </div>
      </div>
    </div>
  </section>
  <section class="pl-brand-section pl-brand-section--cta">
    <div class="pl-wrap pl-brand-cta">
      <figure class="pl-brand-cta__media">
        <img src="' . $img('ueber-uns.png') . '" alt="MasterDesk Demo kennenlernen" loading="lazy" width="640" height="480">
      </figure>
      <div class="pl-brand-cta__body">
        <h2>Demo kennenlernen</h2>
        <p>Unverbindlich testen, wie Angebote, Aufträge und Kunden in einem System zusammenlaufen.</p>
        <a class="pl-btn pl-btn--secondary" href="/page/kontakt" data-href="/page/kontakt">Kontakt aufnehmen</a>
      </div>
    </div>
  </section>
</div>';
}

/** @param callable(string): string $img */
function poolshop_content_html_leistungsspektrum(callable $img): string
{
    return poolshop_brand_page_open([
        'kicker' => 'Leistungsspektrum',
        'title' => 'Mehr als nur Pools',
        'lead' => 'Fenster, Überdachungen, Zäune und kompletter Poolbau aus einer Hand.',
        'skip_hero' => true,
    ]) . '
  <section class="pl-brand-services-panel" aria-labelledby="pl-services-title">
    <div class="pl-brand-services-panel__photo" aria-hidden="true">
      <img src="' . $img('leistungsspektrum-photo.png') . '" alt="Mehr als nur Pools – Fenster, Überdachungen, Pergolen, Sichtschutz und Zäune" loading="lazy" width="1024" height="683">
    </div>
    <div class="pl-wrap pl-brand-services-panel__inner">
      <img class="pl-brand-services-panel__logo" src="images/masterdesk-logo.svg" alt="MasterDesk" width="120" height="40" loading="lazy" decoding="async">
      <div class="pl-brand-services-panel__copy">
        <h2 class="pl-brand-services-panel__title" id="pl-services-title">Mehr als nur Pools</h2>
        <div class="pl-brand-services-panel__boxes">
          <article class="pl-brand-story-box">
            <span class="pl-brand-story-box__icon" aria-hidden="true">
              <span class="material-symbols-outlined">window</span>
            </span>
            <div class="pl-brand-story-box__body">
              <h3>Fenster &amp; Glas</h3>
              <p>Hochwertige Fenster- und Aluminiumlösungen für beste Isolierung und modernes Design.</p>
            </div>
          </article>
          <article class="pl-brand-story-box">
            <span class="pl-brand-story-box__icon" aria-hidden="true">
              <span class="material-symbols-outlined">roofing</span>
            </span>
            <div class="pl-brand-story-box__body">
              <h3>Überdachungen &amp; Pergolen</h3>
              <p>Maßgeschneiderte Pooldächer und Pergolen für wetterunabhängigen Wohlfühlkomfort.</p>
            </div>
          </article>
          <article class="pl-brand-story-box">
            <span class="pl-brand-story-box__icon" aria-hidden="true">
              <span class="material-symbols-outlined">fence</span>
            </span>
            <div class="pl-brand-story-box__body">
              <h3>Zäune &amp; Sichtschutz</h3>
              <p>Einfriedungen und Zäune für Privatsphäre und Sicherheit auf Ihrem Grundstück.</p>
            </div>
          </article>
        </div>
        <p class="pl-brand-services-panel__motto">
          <em>Kompletter Poolbau aus einer Hand</em>
          <span class="pl-brand-services-panel__check material-symbols-outlined" aria-hidden="true">check</span>
        </p>
      </div>
    </div>
  </section>
</div>';
}

/** @param callable(string): string $img */
function poolshop_content_html_kontakt_standort(callable $img): string
{
    return poolshop_brand_page_open([
        'kicker' => 'Kontakt & Standort',
        'title' => 'Besuchen Sie CodeKreativ',
        'lead' => 'Beratung zu Website, Software und MasterDesk Pro – persönlich oder online.',
    ]) . '
  <section class="pl-brand-section pl-section-surface">
    <div class="pl-wrap">
      <header class="pl-section-head">
        <h2 class="pl-section-title">So erreichen Sie uns</h2>
        <div class="pl-section-head__rule" aria-hidden="true"></div>
      </header>
      <div class="pl-brand-cards pl-brand-cards--2">
        <article class="pl-brand-card pl-brand-card--highlight">
          <span class="pl-brand-card__icon material-symbols-outlined" aria-hidden="true">location_on</span>
          <h3>Adresse</h3>
          <p>Schubertgasse 6c<br>3435 Erpersdorf</p>
          <p><a class="pl-brand-link" href="https://maps.google.com/maps?q=Schubertgasse+6c,+3435+Erpersdorf" target="_blank" rel="noopener noreferrer">Route planen ↗</a></p>
        </article>
        <article class="pl-brand-card pl-brand-card--highlight">
          <span class="pl-brand-card__icon material-symbols-outlined" aria-hidden="true">storefront</span>
          <h3>Beratung</h3>
          <p>Telefon <a class="pl-brand-link" href="tel:+436604901908">+43 660 / 490 19 08</a><br>E-Mail <a class="pl-brand-link" href="mailto:office@codekreativ.at">office@codekreativ.at</a></p>
        </article>
      </div>
    </div>
  </section>
</div>';
}

/** @return list<string> */
function poolshop_content_retired_page_slugs(): array
{
    return ['standort', 'unsere-geschichte', 'warum-lutrax'];
}

/**
 * @return list<array{menu:string,label:string,link_type:string,page_slug?:string,sort_order:int,anchor?:string}>
 */
function poolshop_content_header_menu_items(): array
{
    return [
        ['menu' => 'header', 'label' => 'Konfigurator', 'link_type' => 'home', 'sort_order' => 10],
        ['menu' => 'header', 'label' => 'Warum MasterDesk', 'link_type' => 'page', 'page_slug' => 'warum-masterdesk', 'sort_order' => 20],
        ['menu' => 'header', 'label' => 'Mehr als nur Pools', 'link_type' => 'page', 'page_slug' => 'leistungsspektrum', 'sort_order' => 30],
        ['menu' => 'header', 'label' => 'Über uns', 'link_type' => 'page', 'page_slug' => 'ueber-uns', 'sort_order' => 40],
        ['menu' => 'header', 'label' => 'Referenzen', 'link_type' => 'references', 'sort_order' => 50],
        ['menu' => 'header', 'label' => 'Kontakt & Standort', 'link_type' => 'contact', 'sort_order' => 60],
    ];
}

/**
 * @return list<array{menu:string,label:string,link_type:string,page_slug?:string,sort_order:int,deactivate?:bool}>
 */
function poolshop_content_footer_menu_items(): array
{
    return [
        ['menu' => 'footer_unternehmen', 'label' => 'Warum MasterDesk', 'link_type' => 'page', 'page_slug' => 'warum-masterdesk', 'sort_order' => 10],
        ['menu' => 'footer_unternehmen', 'label' => 'Mehr als nur Pools', 'link_type' => 'page', 'page_slug' => 'leistungsspektrum', 'sort_order' => 20],
        ['menu' => 'footer_unternehmen', 'label' => 'Über uns', 'link_type' => 'page', 'page_slug' => 'ueber-uns', 'sort_order' => 30],
        ['menu' => 'footer_unternehmen', 'label' => 'Kontakt & Standort', 'link_type' => 'contact', 'sort_order' => 40],
    ];
}

/** @return list<string> */
function poolshop_content_deactivate_menu_labels(): array
{
    return [
        'Standort',
        'Unsere Geschichte',
        'Kontakt',
        'Leistungsspektrum',
    ];
}

/** @return array<string,string> */
function poolshop_content_site_settings(): array
{
    return [
        'website_contact_street' => 'Schubertgasse 6c, 3435 Erpersdorf',
        'website_tagline' => 'CRM & ERP von CodeKreativ – in dieser Demo am Beispiel Pool & Outdoor.',
    ];
}
