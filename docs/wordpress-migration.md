# Migrating Smileawhile Dental to WordPress

> **Status (Dec 2026): stage 2 is live on the client's WordPress (Cloudways staging URL).**
> The site runs as the theme **"Smileawhile Dental"**, generated from this repo with `npm run wp-theme`
> (→ `wordpress/smileawhile.zip`). Every page is pixel-identical to the Netlify preview, and the content
> is now edited in wp-admin:
>
> | What | Where in wp-admin | Feeds |
> |---|---|---|
> | Phone, email, address, hours, booking button text, doctor name, reviews/social links, form recipient | **Practice details** | header, footer, contact blocks, schema, every page |
> | Patient reviews (+ which show on the homepage) | **Reviews** (+ Review categories) | homepage, Testimonials page |
> | Team members and photos | **Team** | Our Practice page |
> | Doctor introduction, bio, credentials | **Team → Doctor profile** | homepage, Our Practice page |
> | Homepage text and photos, section order | **Pages → Home** (11 "Smileawhile sections" blocks) | homepage |
> | Page headings, intro lines, Google title/description | **Page header** block at the top of each inner page | that page |
> | Our Practice: doctor photo, team intro, gallery (5 photos + captions), directions, hours text | **Pages → Our Practice** | Our Practice |
> | Services hub, Testimonials, Contact section text | **Pages → Services / Testimonials / Contact** | those pages |
> | Each service: summary, intro, photo, treatments, 3 steps, technology used, FAQs (+ FAQ schema) | **Pages → Services → (service)**, "Service details" block | service page, Services hub card, header menu |
> | Each service's "Real results" photos (up to 6; single photos or before/after pairs, with captions) | same block → **Real results (photos)** | service page (section hidden when empty) |
> | Privacy and Terms wording, "sample text" notice, last-updated line | **Pages → Privacy / Terms** (text edited directly on the page) | those pages |
> | Photo cropping | Media Library → image → **Focus point** | any photo picked in WordPress |
>
> **How it works.** `scripts/wp/compile.mjs` compiles the same HTML templates the static build uses into
> PHP (`templates/*.php`); `inc/runtime.php` renders them with data where WordPress values override the
> bundled defaults (`src/data/*.json`). Page sections are dynamic blocks (`wp/blocks.json` lists each
> block's fields, limits and item counts, and `"pages"` the blocks each page starts with; defaults live in
> `src/data/content.json`, `pages.json` and `services.json`). On first admin visit after a theme upload, any
> designed page that is still empty gets its starting blocks (pages with content are never touched). A page
> without blocks still renders the compiled template, so removing all blocks falls back to the default. The design, markup
> and motion stay in the repo; the client edits words, photos, lists and order, not styling.
>
> **Proof it's identical:** `php scripts/wp/identity-test.php --saved` renders every route against
> stubbed WordPress (with settings saved unchanged, Reviews/Team seeded, and every page built from its
> blocks, untouched and re-saved) and compares with `dist/`. Run it after any template change.
>
> **Design or code changes:** edit the repo, run `npm run wp-theme` and the identity test, then upload the
> zip in Appearance → Themes → Add New → Upload ("Replace current with uploaded"). Content entered in
> wp-admin is kept. Don't edit theme files on the server; they're overwritten on the next upload.
>
> **Client case photos:** the 15 photos the practice sent (`assets/images/`, processed by `npm run images -- cases`
> into `public/images/cases/`) fill the "Real results" sections. They are flagged as sample content (review
> mode `?review=1` and the build's content guard list them) until the practice confirms each is its own
> patient with signed photo consent, or licensed. Several look like they came from other practices'
> websites; remove any that aren't cleared before launch.
>
> **Not yet editable in wp-admin:** the appointment form's reason list, the 404 page, and the service
> pages' names and web addresses (fixed, since the menu and schema depend on them). These still come
> from the repo.
>
> The sections below were the original hand-porting plan; keep them for reference.


A step-by-step guide for the developer moving this site from the Netlify preview to the client's
WordPress install (Cloudways). The site was built to be ported: every section is a self-contained
HTML partial with a `WP:` note saying what it becomes. **Rebuild it as a custom classic theme**; don't
paste it into a page builder. Elementor/Divi would drop the motion system, add 300–600 KB of CSS/JS
and lose the 96–100 Lighthouse scores.

> **Security first.** Access details for the WordPress admin, database and SFTP were shared by chat.
> Use them only from a password manager, never commit them to this repo, and ask the client to rotate
> all three once you have access (and again at launch).

---

## 1 · See the site you're converting

| What | How |
|---|---|
| All 14 pages, live | https://smileawhile-dental-preview.netlify.app/ |
| Which content is sample | add `?review=1` to any URL: every placeholder gets a dashed amber outline |
| Run it locally (live reload) | `npm ci` then `npm run dev` → open the printed localhost URL |
| The built HTML of every page | `npm run build:preview` → `dist/` (this is the rendered markup you port) |
| One-file homepage (double-click) | `preview/smileadental-homepage.html` |
| Page list and URLs | `docs/sitemap.md` |
| Sample content still to replace | `docs/content-gaps.md` (134 items) |

The root `index.html` and the page folders are **templates** (`<!-- @include … -->`), so they render blank
if opened directly. Always look at `dist/` or the dev server.

**Tip:** port from `dist/*.html` (final markup) and keep `src/` open alongside it to see where each
piece of data comes from.

---

## 2 · Prepare WordPress (staging)

1. **Back up first.** Cloudways → Application → Backup now.
2. **Settings → Reading:** tick "Discourage search engines" until launch.
3. **Settings → Permalinks:** "Post name" (`/%postname%/`), so URLs match the current site exactly.
4. **Plugins** (keep it to this list):
   - **ACF Pro**: page fields, repeaters, options page
   - **Gravity Forms**: appointment form
   - **Yoast SEO** or **Rank Math**: titles and meta (take the copy from `src/data/pages.json`)
   - A caching plugin. Cloudways **Breeze** is fine; don't let it minify or combine JS (it breaks module scripts).
5. Remove the default themes and plugins you won't use.

---

## 3 · Theme skeleton

Create `wp-content/themes/smileawhile/` and upload it by SFTP (or deploy it from git):

```
smileawhile/
  style.css                     theme header only
  functions.php                 enqueue assets, CPTs, menus, ACF options page, image sizes
  header.php  footer.php        from src/partials/page-start.html / page-end.html + header/footer sections
  front-page.php                homepage: get_template_part() for each section, in index.html order
  page-our-practice.php         our-practice/index.html
  page-testimonials.php         testimonials/index.html
  page-contact.php              contact/index.html
  page.php                      privacy / terms (plain content)
  archive-service.php           services/index.html (hub)
  single-service.php            src/templates/service.html
  404.php                       404.html
  template-parts/
    header.php  sticky-cta.php  cta-band.php  contact.php  appointment.php
    home/hero.php  about.php  office.php  treatments.php  reviews.php
         technology.php  doctor.php  tour.php
  assets/                       built CSS / JS / fonts / icons (step 4)
```

Every `src/sections/<name>/<name>.html` has a comment at the top such as
`WP: template-parts/home/treatments.php · items = ACF repeater (title, text, tags, image)`.
That comment is your spec for the file.

---

## 4 · CSS, JS and fonts

All styles and scripts (GSAP, ScrollTrigger, SplitText and Lenis included) compile into **one CSS file
and one JS file**.

1. `npm run build:preview`, then copy these into `smileawhile/assets/`:
   - `dist/assets/style-*.css` → `assets/site.css`
   - `dist/assets/main-*.js` → `assets/site.js`
   - `public/fonts/` → `assets/fonts/`
2. In `site.css`, change `url(/fonts/…)` to `url(fonts/…)` (one find-and-replace).
3. Enqueue them in `functions.php`:

```php
add_action('wp_enqueue_scripts', function () {
  $v = wp_get_theme()->get('Version');
  wp_enqueue_style('smileawhile', get_theme_file_uri('assets/site.css'), [], $v);
  wp_enqueue_script('smileawhile', get_theme_file_uri('assets/site.js'), [], $v, ['in_footer' => true]);
});
// site.js is an ES module
add_filter('script_loader_tag', function ($tag, $handle) {
  return $handle === 'smileawhile' ? str_replace('<script ', '<script type="module" ', $tag) : $tag;
}, 10, 2);
```

4. Copy the font preload `<link>` from `page-start.html` into `header.php` (font path updated).
5. Rebuild and copy again whenever you change `src/` (or add `build.manifest` to `vite.config.js` and
   read the manifest in PHP, if you'll keep developing in Vite).

**Golden rule: keep the markup identical.** The JS finds elements by class and `data-*` attributes
(`data-treatments`, `data-reveal`, `data-tech-glow`, `data-hide-sticky` …). If the PHP outputs the same
HTML as `dist/`, every animation works with no JS changes.

---

## 5 · Converting the template syntax

| In this repo | In the theme |
|---|---|
| `<!-- @include src/sections/x/x.html -->` | `get_template_part('template-parts/home/x')` |
| `{{site.phone.display}}` | `get_field('phone_display', 'option')` (ACF options page) |
| `{{#each site.featured as f}} … {{/each}}` | `while (have_rows('featured')) : the_row(); … endwhile;` |
| `{{f.title}}` inside a loop | `get_sub_field('title')` |
| `{{#if x}}` / `{{#unless x}}` | `if ( … ) :` / `if ( ! … ) :` |
| `{{@n}}` (01, 02 …) | `str_pad($i + 1, 2, '0', STR_PAD_LEFT)` |
| `{{bookHref}}` | `#appointment` on pages with the form, else `/contact/#appointment` |
| `<!-- @picture name ratio … -->` | `wp_get_attachment_image($id, 'large', false, ['class' => '…', 'sizes' => '…'])` |
| Header nav (`site.nav`) | `wp_nav_menu(['theme_location' => 'primary'])` + a small walker for the Services mega menu |
| `data-dummy="true"` | delete it when you put in real content |

Escape everything: `esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()` for rich text.

**Images:** upload originals to the Media Library and let WordPress make the sizes. Register the ratios
the design uses (`add_image_size()` for 16:10, 4:3, 4:5 and 3:2 with hard crop). Keep the
`width`/`height` attributes and `loading="lazy"` on everything below the hero; that's what keeps CLS
at 0. Hero and the first treatment image: `loading="eager"`. Hero only: `fetchpriority="high"`.

---

## 6 · Content model

Import from the JSON files in `src/data/`. The key names map straight to ACF field names.

| Data file | WordPress |
|---|---|
| `site.json` | ACF **options page** "Practice details": name, phone, email, address, hours, social, trust logos, featured treatments, technology, stickyBar, map |
| `services.json` → `categories[]` | **Service** CPT (6 posts, rewrite slug `services`): fields `summary`, `intro`, `notice`, `items` (repeater: name, text), `steps`, `tech`, `faqs` (repeater: q, a), `image` |
| `team.json` | **Team** CPT: `doctor` + `members` (role, bio, photo) |
| `reviews.json` | **Review** CPT + taxonomy **Review category** (`categories[]`), or a Google reviews plugin |
| `pages.json` | Yoast/Rank Math title + meta description per page |
| `src/templates/legal-*.html` | Privacy and Terms as normal pages (sample text: needs the client's legal copy) |

For speed, write a small WP-CLI script that reads the JSON and creates the posts and ACF values (an
hour or two of work, and it saves re-typing 31 sub-services by hand).

**Keep the URLs identical:** `/our-practice/`, `/services/`, `/services/dental-implants/`,
`/testimonials/`, `/contact/`, `/privacy/`, `/terms/`.

---

## 7 · Appointment form (Gravity Forms)

1. Create the form "Request an appointment" with the fields **in this order**, so the IDs match
   (field map is also in `src/sections/appointment/appointment.html`):

   | ID | Field | Type |
   |---|---|---|
   | 1 | Full name | Name (simple) |
   | 2 | Phone | Phone (standard) |
   | 3 | Email | Email |
   | 4 | Patient type | Radio: New patient / Existing patient |
   | 5 | Reason for visit | Drop Down (options: `site.json` → `form.reasons`) |
   | 6 | Preferred day | Drop Down |
   | 7 | Preferred time | Drop Down |
   | 8 | Message | Paragraph (optional) |

   Turn on the anti-spam honeypot. Notifications go to the practice inbox, with a confirmation email to the patient.
2. **Option A (keeps the custom design, recommended):** keep the theme's form markup. Set its
   `data-endpoint` to `/wp-json/gf/v2/forms/{FORM_ID}/submissions` and map the field names to
   `input_1 … input_8` (the Name field takes `input_1_3` / `input_1_6`). The theme JS already handles
   validation, loading, success and error states. Test that the submissions endpoint accepts
   unauthenticated posts on this install, and test the spam protection.
3. **Option B:** output the form with `gravity_form()` and restyle Gravity Forms' markup to match. This is
   simpler to maintain but takes more CSS work, and the custom inline error states are lost.

**Privacy:** this is a dental practice, so tell patients not to put medical details in the message box
(the copy already says so). Don't store submissions longer than needed (Gravity Forms → Personal Data
settings).

---

## 8 · SEO and schema

- `header.php` needs the **Dentist JSON-LD** from `src/partials/page-start.html`. Fill it from the options
  page. Service pages also output the FAQ schema (`faqSchema` in `services.json`).
  Turn off the SEO plugin's own LocalBusiness schema so there aren't two.
- Hours are sample data and are kept out of the schema on purpose. Add `openingHours` only once the client
  confirms the real hours.
- Titles and meta descriptions: from `src/data/pages.json` and each service's `metaDescription`.
- The **old site's URLs** need 301 redirects to the new pages. Crawl the current live site, map each URL
  and add the redirects (Rank Math / Redirection plugin) before switching DNS.

---

## 9 · Replace the sample content

Work through `docs/content-gaps.md`. Everything marked sample needs real content from the client before launch:
doctor bio and credentials, team names and photos, reviews (real, with permission), office hours, email,
social links, trust logos (with permission), service copy sign-off, and the stock photos (replace them with practice
photography where possible).

Final check on staging: view the source of each page and search for `data-dummy`. There should be none.

---

## 10 · QA before launch

- [ ] Every page matches the Netlify preview at 375, 768, 1024 and 1440 px
- [ ] Featured Treatments pins and steps on desktop; carousel on mobile; tabs work with the keyboard
- [ ] Reduced motion (OS setting) → no pin, simple fades
- [ ] Mobile sticky "Call / Book" bar shows, and hides over the form and footer
- [ ] Appointment form: validation, a real submission arrives, confirmation email, spam test
- [ ] Map loads on click; phone links dial; directions link opens
- [ ] 404 page; menus (incl. Services mega menu) on desktop and mobile
- [ ] Lighthouse mobile ≥ 90 performance, 100 accessibility; **CLS = 0**
- [ ] No console errors; caching plugin doesn't combine or defer the module script
- [ ] No phrases claiming emergency calls ("24/7", "day or night", "on-call"): the practice does not take them

## 11 · Go live

1. Untick "Discourage search engines". Remove any `noindex` (the Netlify preview had one).
2. Point the domain to Cloudways, add the SSL certificate (Let's Encrypt), force HTTPS.
3. Add the old-site redirects; submit the sitemap in Google Search Console.
4. Update the Google Business Profile website link if it changes.
5. Take down or password-protect the Netlify preview so it doesn't compete in search.
6. Ask the client to rotate the admin, database and SFTP passwords.
