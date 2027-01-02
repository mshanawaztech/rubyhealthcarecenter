# Ruby Health Care Center — Project Plan

> End-to-end plan for taking Ruby Health Care Center (OPD clinic, Gachibowli, Hyderabad) from a launch website to a patient portal, a mobile app and a marketing engine for online bookings.
>
> **Owner:** Shahnawaz · **Last updated:** 1 Jan 2027 · **Status:** Phase 2 live on production up to tag `v2.19.0` (1 Jan 2027): all 12 care and growth items are live, including the Telugu, Hindi and Urdu website. See §5.1b and §14.

---

## 1. Vision and goals

**Vision:** Make Ruby Health Care Center the easiest clinic in Gachibowli to find, trust and book, whether patients walk in, call, or book from the website, app or social media.

**Goals**

| # | Goal | How we measure it |
|---|------|-------------------|
| G1 | Launch a professional website before opening day | Site live on `rubyhealthcarecenter.com` with SSL, map and contact details, before the opening date |
| G2 | Fill the opening-day free check-up camp | Number of walk-ins and registrations on opening day |
| G3 | Shift bookings online | % of appointments booked online (target: 30% by month 6 of the portal) |
| G4 | Bring patients back | % of follow-ups booked; repeat-visit rate |
| G5 | Make every marketing rupee measurable | Bookings and revenue per campaign, tracked by promo code and UTM link |

---

## 2. Where we are today (Phase 0: Foundations)

| Item | Status | Notes |
|------|--------|-------|
| Domain `rubyhealthcarecenter.com` | ✅ Done | Registered at Hostinger, privacy protection on |
| Hosting | ✅ Done | Hostinger **Premium**, 48 months (PHP, MySQL/MariaDB, SSH, Git; **no Node.js**) |
| Business email | ✅ Done | Zoho Mail Lite: `accounts@` (primary), `info@`, `appointments@`; MX, SPF, DKIM and DMARC (`p=none`) verified |
| Brand look | ✅ Done | Ruby gem logo, teal palette, Manrope + Inter fonts |
| Clickable prototype | ✅ Done | `prototype/index.html`: website, patient, reception, telecaller, doctor and admin views (sample data) |
| Stationery | ✅ Done | Letterhead, offer letter (PDF + Word), prescription pad, payment receipt, daily collection report |
| Launch marketing designs | ✅ Done | A4 opening-day banner, social post, visiting cards (placeholders for date, hours, phone) |
| GitHub repo | ✅ Done | `mshanawaztech/rubyhealthcarecenter` |
| Clinic phone number | ⏳ To do | Needed for website, cards, banner, Google listing |
| Opening date and hours | ⏳ To do | Needed for banner, website, Google listing |
| Doctors' names, qualifications, registration numbers | ⏳ To do | Needed for website and prescriptions |
| DMARC to `p=quarantine` | ⏳ To do | About one week after email has run cleanly |

---

## 3. Roadmap at a glance

```
Phase 0  Foundations ............. ✅ nearly done (real content still to come)
Phase 1  Launch website (v1.x) ... ✅ live on 25 Dec 2026 (v1.0.1); v1.0.2 adds the patient confirmation email
Phase 2  Patient portal (v2.x) ... reception + queue first, then monitor, doctor desk, booking, payments, ~10–14 weeks
Phase 3  Mobile app (v3.x) ....... PWA first, then Android/iOS, ~8–10 weeks
Phase 4  Growth (ongoing) ........ social campaigns, promo codes, reviews, referrals
```

Phases overlap a little: marketing (Phase 4) starts with the opening-day camp, and the app can't start until the portal's booking API is stable.

---

## 4. Phase 1 — Launch website (v1.x)

**Goal:** A fast, trustworthy public website live before opening day. Booking is by phone or WhatsApp at this stage; online booking comes in Phase 2.

### 4.1 Scope

**Pages**
- **Home:** hero, clinic timings, "Book by phone / WhatsApp" buttons, opening-day free check-up banner
- **Services:** general OPD consultation, pediatric OPD, diabetes and BP care, health check-ups, minor procedures (final list from the doctors)
- **Doctors:** profile per doctor (photo, qualifications, registration number, board certification, pediatric/general medicine scope and shift)
- **Opening day / Health camp:** the free sugar, BP and health check-up event (date, time, what's included)
- **Contact:** address, Google Map, phone, email, timings, WhatsApp click-to-chat
- **Legal:** Privacy Policy (DPDP Act 2023), Terms of Use, Medical Disclaimer

The hired physician provides General Medicine and Pediatric OPD services. Marketing may state **15+ years of clinical experience** only after the doctor and clinic have verified the exact qualification, active medical council registration and board certifications; no outcome or superiority claims are permitted.

**Features**
- Contact / call-back request form, emailed to `info@` and stored in Drupal
- WhatsApp click-to-chat and click-to-call buttons on mobile
- Content editable by clinic staff (no developer needed to change timings, doctors or notices)
- SEO: meta tags, XML sitemap, clean URLs, LocalBusiness / MedicalClinic schema
- Google Analytics 4 or a privacy-friendly alternative, plus UTM tracking for campaigns
- Fast and mobile-first (most visitors will come from phones and social media)

### 4.2 Technical approach
- **Drupal 11** (PHP 8.3) on Hostinger Premium, MariaDB
- Custom theme `ruby` built from the prototype's design
- Content types: Page, Doctor, Service, Notice/Event; Webform for contact and call-back requests
- Contrib modules: Pathauto, Metatag, Simple XML Sitemap, Webform, Admin Toolbar, Redirect, Schema.org Metatag (plus Honeypot or CAPTCHA for spam)
- Config in Git (`config/sync`) and deployed with `drush deploy`. See README.md.

### 4.3 Milestones

| Week | Milestone | Branch / tag |
|------|-----------|--------------|
| 1 | Repo scaffold, DDEV local setup, CI/CD pipeline deploying to staging | `feature/scaffold`, `feature/ci-cd` |
| 2 | Theme `ruby`, content types, Home + Contact pages | `feature/theme-ruby`, `feature/content-model` |
| 3 | Services, Doctors, Health-camp page, forms, SEO, legal pages | `feature/*` → `develop` |
| 4 | Content entry, QA on phones, go-live checklist, launch | `release/1.0.0` → `main`, tag `v1.0.0` |

### 4.4 Go-live checklist
- [ ] Real content: phone, hours, doctors, services, opening date
- [x] SSL active; `http://` and `www.` redirect to `https://rubyhealthcarecenter.com`
- [x] Forms deliver to Zoho inboxes (clinic copy verified 25 Dec 2026; patient confirmation in v1.0.2)
- [ ] Privacy policy, terms and disclaimer published
- [ ] Tested on Android and iPhone, at slow 3G
- [ ] Google Business Profile created and verified (the biggest source of local patients)
- [ ] Sitemap submitted in Google Search Console
- [ ] Analytics and UTM tracking checked
- [x] Backups confirmed (Hostinger + our own nightly DB and files dump, 14 days, `scripts/backup-remote.sh`)
- [ ] QR codes on banner and cards open the live site

**Definition of done:** v1.0.0 tagged, live on production, checklist complete.

---

## 5. Phase 2 — Patient portal (v2.x)

**Goal:** Patients book and pay online; staff run the day from the portal. This turns the prototype's patient, reception, telecaller, doctor and admin views into real features.

### 5.1 Scope by release

Order agreed on 25 Dec 2026: run the clinic day from the portal first (reception, queue, monitor, doctor), then open online booking and payments.

| Release | Features |
|---------|----------|
| **v1.0.2 Patient confirmation** | Call-back form also emails the patient when they give an email address: receipt, the number we will call, clinic address and the 108/112 emergency line. Never repeats the reason or message. |
| **v2.0 Reception and live queue** ✅ released 27 Dec 2026 (v2.0.0, v2.0.1) | Day queue with daily tokens (`RHC001`), walk-in registration, patient search and matching by name + phone (ID-assisted scan later), check-in with vitals (BP, pulse, temperature °C, weight, SpO₂), status flow (`Arrived → Waiting → Called → With doctor → Completed`, plus `No-show`, `Cancelled`, `Squeeze-in`), squeeze-ins when the hourly pool is full, audit log of every change, cash/UPI payment recording at the desk and the daily collection report |
| **v2.1 Waiting-room monitor and live wait** | Full-screen screen at a secret link (no login, replaceable in settings): now serving, next 6 tokens, waiting count and estimated wait; **token numbers only, no names**; chime and spoken call; reconnects by itself; not cached or indexed. Live wait line on the home and contact pages (off by default; only during OPD hours on days the desk is used). Shift start/end times in settings drive capacity; wait uses the median of real consultation times once 20 are timed. Also: staff idle sign-out, privacy consent and shift capacity shipped in v2.0 |
| **v2.2 Doctor desk** (v2.2a and v2.2b built 28 Dec 2026) | **v2.2a:** new `ruby_clinic` module. Doctor desk for the current shift (call next, not here, start/continue, print, blank slip); consultation with complaint, findings, diagnosis, advice, prescription rows (clinic medicine list with usual doses, plus free text) and follow-up date; finishing locks the record and completes the visit, later changes only as dated correction notes; prescription prints on A5/A4 letterhead with the doctor's name, qualifications and registration number; blank slip to write by hand; past records for doctors and nurses, every view logged in the audit log; nobody can delete a record. Decisions 28 Dec: full record, doctors and nurses read, list + free text. **v2.2b (built):** finishing creates the patient's secure link (/rx/…) and a 6-digit code printed on the prescription; the page shows nothing until the code is entered, allows 5 wrong codes an hour per link and address, expires after 90 days (setting), is never cached or indexed, and every opening is logged; the link is emailed automatically from appointments@ when the patient has an email (optional field at registration), with no code or medical details in the email; staff can copy the link for WhatsApp from the clinic phone, or add an email and resend. **Later:** automatic SMS/WhatsApp once a provider and DLT registration are chosen; verification QR on the print |
| **v2.3 Online booking** (built 30 Dec 2026, `ruby_booking`, off until switched on) | Doctor/shift availability with 10 patients per doctor-hour (configurable), **guest booking** (name + mobile, no account) or **sign-in with an email code** to see bookings; confirmation by email (SMS/WhatsApp once DLT is done); reschedule/cancel; online bookings join the same server-side queue |
| **v2.4 Payments** | Gateway-neutral payment layer: pay at clinic (cash/UPI recorded at reception) from day one; **Razorpay, Cashfree and PhonePe PG** as switchable adapters, each enabled after its KYC; receipts, refunds, webhook verification, reconciliation into the daily collection report |
| **v2.5 Patient records** | Patient profile, prescriptions, lab report uploads (private files), receipts, family members; patient access and deletion requests (DPDP) |
| **v2.6 Digital orders** | Structured prescriptions, lab and X-ray orders; patient-consented sharing with a chosen pharmacy, lab or X-ray centre through a secure expiring link; results uploaded back; doctor results inbox; consent and sharing log |
| **v2.7 Clinic assistant ("Ask Ruby")** | **Scripted FAQ** answering only from clinic-approved text (timings, fees, booking, test preparation, reading a prescription); emergency words answered with 108/112; AI model optional later |
| **v2.8 Promotions** | Promo codes and first-visit discounts (see section 7), referral tracking |
| **v2.9 Telecaller** | Phone booking console, payment links, call log, follow-up reminders |
| **v2.10 ABDM** | Register as a Health Information Provider so prescriptions and reports also reach the patient's ABHA app |
| **v2.11 Messages hub** (first part live 30 Dec 2026: Clinic mail, Inbox/Sent/Compose from the aliases, `ruby_mail`) | All clinic email in the portal: the app sends from the right address (`appointments@` bookings and reminders, `info@` call-backs and enquiries, `accounts@` receipts, payslips and HR, optional `careers@`), reads the shared Zoho inbox in the background and files each reply against the patient, booking, applicant or staff member; compose with a chosen sender; no medical details in email |
| **v2.12 Staff attendance, roster and leave** | QR check-in/out at the clinic (no biometrics), shift roster (doctor rosters set online booking capacity), missed-punch and leave requests with approval, holiday calendar; approved doctor leave closes slots, shows a website notice and emails affected patients |
| **v2.13 Careers and onboarding** (built 30 Dec 2026, `ruby_careers`: job posts, private CVs, pipeline, interview emails, offer letters accepted online, staff logins) | Public job posts (Google job search markup), applications with private CV storage deleted after 6 months, hiring pipeline, interview invitations, offer letters from the clinic template, registration checks (medical / nursing council), joining checklist, same-day access removal on exit |
| **v2.14 Payroll handoff and compliance** | Pay models (fixed, per consultation from completed visits, revenue share); monthly export to Zoho Payroll (or the CA), payslips back to the staff app; bank bulk-payment file; licence and certificate expiry reminders; headcount thresholds (e.g. ESI) flagged for the CA; HR data restricted to an HR-admin role with view logging |

**Quick wins alongside the releases:** call-back inbox with status, nightly summary email to the owner, uptime alerts, weekly off-server backup copy, deploy retry on SSH timeouts, live wait time on the website (with v2.1).

**Build order (original plan):** ~~finish v2.0~~ (done) → ~~v2.1 monitor~~ → ~~v2.2 doctor desk~~ (live with release tag v2.3.0) → ~~v2.12 roster and doctor leave~~ → ~~v2.3 online booking~~ (built) → v2.11 messages hub → v2.4 payments → v2.13 careers → v2.14 payroll → v2.5–v2.10.


### 5.1a Release history (production tags)

Tag numbers follow the order things shipped, not the feature numbers in the table above.

| Tag | What shipped |
|-----|--------------|
| `v2.11.x` | Ask Ruby as a chat button on every page; staff login in the top bar |
| `v2.12.0` | Promotions: online launch offer (10% off for the first 100 patients, once per mobile) and promo codes (10 days by default); Book a visit on the home page; consultation fee ₹500 |
| `v2.13.x` | Phone booking for reception with follow-ups due; booking channel and "booked by"; doctor follow-up filled 10 days ahead; layout fixes |
| `v2.14.0` | Nightly summary email to the owners; app shortcuts and offline emergency page (108/112) |
| `v2.15.0` | Payroll handoff (Zoho Payroll export), filed emails on patient pages, uptime alerts, weekly encrypted off-server backup by email |
| `v2.16.0` (1 Jan 2027) | Items 1, 2, 3, 5, 9, 10 and 12 of §5.1b |
| `v2.17.0` (1 Jan 2027) | Items 6, 7 and 8 of §5.1b |
| `v2.18.0` (1 Jan 2027) | Item 11 of §5.1b: two-step staff login |
| `v2.19.0` (1 Jan 2027) | Item 4 of §5.1b: Telugu, Hindi and Urdu website |
| `v2.19.1` (1 Jan 2027) | Opening hours per language; config sync path fixed for production's status report |
| `v2.20.0` (1 Jan 2027) | Universal banner (official website, "How to know it is us", Translate menu), website alerts (`ruby_alerts`), one footer on every page, new logo and hero, WCAG 2.2 AA fixes and an Accessibility page |
| `v2.21.0` (2 Jan 2027) | Search visibility: search descriptions in each language, language links (hreflang) on every public page, link previews fixed under /te, /hi, /ur, private-link pages kept out of search (noindex, no referrer), doctor and clinic structured data |
| `v2.22.0` (2 Jan 2027) | Speed: fonts preloaded (no layout shift), service worker registered from a file (the CSP blocked the inline one, so the offline 108/112 page never worked) and updated in the background |
| `v2.23.0` (2 Jan 2027) | Website alerts switched on (the module was missing from the exported config, so v2.20 never installed it); staff attendance QR page fixed (wrong Html class) and refreshes only the image; staff pages accessibility (toolbar logo name, 24px breadcrumb links); service worker address versioned past the CDN; test that every clinic module is enabled |
| `v2.24.0` (releasing) | Online booking needs a real email, proved by a 6-digit code before anything is booked; domain and throwaway-inbox checks; fake mobiles and names with links or digits refused |



- The patient always receives every prescription and order on their phone and in the app, whether or not it is shared.
- Nothing goes to a pharmacy, lab or X-ray centre without the patient's explicit consent for that order and that partner. Each consent and share is logged (who, what, when, which partner) and can be withdrawn before the partner opens it.
- The partner directory is neutral: sorted by distance only, no paid ranking, no default partner, and no referral fees or commissions of any kind.
- Partners see only what they need: patient name and age, the order, and the doctor's name and registration number. No phone number and no clinical notes.
- Every prescription carries the doctor's medical council registration number and a QR code that anyone can scan to confirm it is genuine. Generic names are the default in the prescription form.
- Uploaded results are stored as private files, appear in the patient's record, and wait in the doctor's results inbox until marked reviewed.
- Before launch, confirm the current NMC conduct rules and the Telemedicine Practice Guidelines (for video-consult prescriptions) with a lawyer.

#### Clinic assistant rules (v2.7)

- Answers only from clinic-approved content: timings, fees, services, booking, test preparation, how to read a prescription, how sharing works.
- Never diagnoses, never gives or changes doses, never advises on interactions; it directs those to the doctor or pharmacist and offers a call-back.
- Emergency words (chest pain, breathlessness, fainting, seizures, self-harm and so on) get an immediate 108/112 message.
- Shows a clear "automated assistant, not medical advice" notice; doesn't store chat content linked to the patient's record; reviewed monthly by the clinic.
- Built as a Drupal module calling an AI model through its API from PHP (Hostinger has no Node.js), with the approved FAQ content as its only knowledge source.

#### Booking and queue rules

- The initial hourly limit is **10 patients per doctor-hour**, configurable by doctor, date and time period; the limit may be increased later from the admin screen.
- Online and walk-in patients enter the same server-side queue and capacity model.
- Receptionists may add walk-ins to the queue as squeeze-ins when the configured hourly pool is full. Squeeze-ins go at the end of the queue unless a clinical/manual priority rule is documented and approved.
- A patient moves through `Booked → Arrived → Waiting → Called → With Doctor → Completed`, with `Cancelled`, `No-show`, `Held` and `Squeeze-in` exceptions.
- Queue changes are recorded by staff and appear immediately on the waiting-room monitor.
- Public queue display shows token number plus first name and surname or surname initial only. It does not show phone number, diagnosis, vitals or identity number.
- Token numbers reset each clinic day and use `RHC001`, `RHC002`, and so on.

#### Identity-assisted check-in

- Reception supports manual name/phone entry and a camera-backed identity scanner for Aadhaar, DL, Voter ID, PAN or another accepted photo ID.
- OCR may extract fields, but the receptionist must confirm the result before matching or creating a patient.
- If OCR or a document format is unavailable, staff can enter patient details manually; an identity verification state and staff audit record are still required.
- Store the minimum identity field needed for patient matching. Do not retain an image of the ID or full Aadhaar/PAN number unless a documented, approved legal or operational need exists; restrict masked references and verification audit fields.
- Identity must never affect queue priority. Matching is used only to identify the right patient record.

### 5.1b Care and growth additions (agreed 1 Jan 2027)

Twelve additions to bring patients back, grow bookings and show whether the clinic pays its way. The prototype shows every one of them under **Care and growth** (`prototype/index.html#care`).

| # | Item | Release | Module | Status |
|---|------|---------|--------|--------|
| 1 | Email reminders: booking (day before) and doctor follow-up (2 days before, skipped if already booked) | v2.16.0 | `ruby_engage` | ✅ Live |
| 2 | Live "your turn" link: place in queue and minutes, no names, 36-hour link; emailed on joining, WhatsApp button at reception | v2.16.0 | `ruby_engage` | ✅ Live |
| 3 | Google review request in the after-visit email | v2.16.0 | `ruby_engage` | ✅ Live (needs the review URL in settings) |
| 4 | Telugu, Hindi and Urdu website at `/te`, `/hi`, `/ur` (Urdu right to left): public pages, booking, packages, call-back form, services and camp; emails, Ask Ruby answers and staff screens stay English | v2.19.0 | core language modules; `ruby_site/translations/*.po` | ✅ Live |
| 5 | Referral codes: friend gets ₹50 off a first visit; referrer gets a THANKS code (₹50, 90 days, their mobile only) | v2.16.0 | `ruby_promotions` | ✅ Live |
| 6 | BP and sugar tracker: BP chart from visit vitals, sugar and HbA1c readings, regular check-up plan with recall and "HbA1c due" at reception | v2.17.0 | `ruby_care` | ✅ Live |
| 7 | Children's vaccination card (IAP ACVIP 2023 schedule) with due, overdue and given doses, and parent reminders 3 days ahead | v2.17.0 | `ruby_care` | ✅ Live |
| 8 | Health check-up packages: public page, bookable online, price fixed at booking | v2.17.0 | `ruby_care` | ✅ Live |
| 9 | Profit and break-even dashboard: collected, salaries, expenses, profit, patients a day needed | v2.16.0 | `ruby_finance` | ✅ Live |
| 10 | Expense log with remove and restore | v2.16.0 | `ruby_finance` | ✅ Live |
| 11 | Two-step staff login: authenticator app, 10 backup codes, trusted computer for 30 days; required for administrator, doctor and auditor roles after 5 grace sign-ins | v2.18.0 | contrib `tfa` 1.13 + `key`, `encrypt`, `real_aes`; key check in `ruby_site` | ✅ Live |
| 12 | Private feedback page for every visit, admin feedback list | v2.16.0 | `ruby_engage` | ✅ Live |

**Rules for these items**
- Emails carry no medical details: no condition, test, vaccine or result is named. Vaccination and check-up reminders give only the date.
- Everyone seen gets the same after-visit email (private feedback + Google review). Reviews are never requested only from happy patients.
- The vaccination card follows the IAP 2023 schedule as a reminder tool; the doctor decides each dose, brand and catch-up.
- Chart guide lines (BP 140/90, sugar 126/200, HbA1c 6.5/8) are orientation only; targets are set by the doctor per patient.
- Packages: the doctor sets contents and prices; offers and promo codes don't apply to packages; the price on the day of booking is kept.
- Reminders use the existing switch and time in *Reminders and feedback* settings.
- Everything can be removed and restored (soft delete); nothing is deleted for good from the screens.
- Translations (item 4): the `.po` files in `web/modules/custom/ruby_site/translations/` are the source of truth and are imported on every deploy (edits in the site UI are overwritten). `TranslationsTest` fails if a public string lacks any of the three languages, a placeholder or HTML tag changes, or a file will not import. Legal pages say the English version applies. The clinic name, address, doctors' names, offer names typed by staff, emails and Ask Ruby answers stay English. Ruby, Malan and the doctor read the wording on staging; corrections go into the `.po` files.
- Two-step login (item 11): required for the administrator, doctor and auditor roles (5 sign-ins of grace to set it up); authenticator-app codes (no SMS until DLT); 10 backup codes; "trust this computer" for 30 days; an administrator resets a lost phone (logged); the encryption key is a file outside the website and git on each site (`~/rhc-*/keys/tfa.key`).

### 5.2 Technical approach
- Built as **custom Drupal modules** (`ruby_queue` first, then `ruby_monitor`, `ruby_prescription`, `ruby_booking`, `ruby_payments`, `ruby_records`, `ruby_orders`, `ruby_assistant`, `ruby_promo`), with roles for Patient, Receptionist, Nurse, Telecaller, Doctor, Auditor and Admin
- Patients can act without an account (guest booking with name + mobile); an optional account signs in with a one-time code sent by email, with SMS/WhatsApp codes added after DLT registration
- `ruby_payments` defines one gateway interface with adapters for Razorpay, Cashfree and PhonePe PG plus a manual "paid at clinic" method; the active gateways are chosen in admin, keys live only in `settings.local.php`
- **API-first:** every booking and queue action is exposed through server-validated Drupal controllers/JSON:API or REST, so the monitor and future mobile app use the same backend
- Queue entities and events are the source of truth. Reception and doctor actions append auditable state changes instead of overwriting history silently.
- The waiting-room monitor uses live queue snapshots through a WebSocket/SSE bridge or low-latency server polling for the MVP; the monitor is read-only and never exposes medical details.
- Identity scanning is HTTPS-only, OCR-assisted and receptionist-confirmed. It is not used for Aadhaar authentication or stored as a substitute for consent/legal identity processes.
- Payment gateways: Razorpay, Cashfree and PhonePe PG are all supported through adapters; each is switched on after its KYC, and the clinic can keep one or several
- SMS: India requires **DLT registration** of the sender ID and message templates before transactional SMS can be sent; WhatsApp Business API is an alternative for confirmations
- Optional later: ABHA / ABDM integration for digital health records

### 5.3 Compliance and safety (must-haves before patient data goes live)
- **DPDP Act 2023:** explicit consent at sign-up, a privacy notice, purpose limitation, a way for patients to access and delete data, and breach response
- Identity-document processing follows data minimisation: collect only what is required, mask stored references, avoid retaining scanned images unless legally required and approved, and show a clear verification purpose before use
- Public monitor content is limited to token and patient display name. No phone, diagnosis, vitals or ID number is visible.
- Role-based access: staff see only what their role needs; audit log of who viewed or changed patient records, queue state or identity verification
- Encryption in transit (HTTPS) and for sensitive fields at rest; private file system for lab reports and prescriptions (never in the public `files` folder)
- Prescriptions follow NMC requirements (doctor registration number on every prescription); video consults follow the Telemedicine Practice Guidelines
- Daily automatic database backups kept off the server, with a tested restore
- The receptionist workstation requires session timeout, staff authentication and an approval/audit trail for squeeze-in overrides or manual priority changes.

### 5.4 Hosting check
Shared Premium hosting is fine for the website and an early, low-traffic portal. **Before storing patient records at scale**, review a move to Hostinger Cloud or a VPS (more resources, isolation, cron and queue control). Decide this at the end of v2.0 based on load and data volume.

**Definition of done (Phase 2):** a patient can find a slot, book, pay and get a confirmation; reception registers or verifies booked and walk-in patients, assigns them a daily token and updates a live waiting-room monitor; squeeze-in and no-show actions are auditable; reception runs a full day from the portal; and the daily collection report matches cash and UPI totals.

For the detailed queue and identity design, see [docs/QUEUE_AND_CHECKIN.md](docs/QUEUE_AND_CHECKIN.md).

---

## 6. Phase 3 — Mobile app (v3.x)

**Goal:** One-tap booking from social media and the home screen.

| Step | What | Why |
|------|------|-----|
| **3a. PWA** (v3.0) | Make the portal an installable Progressive Web App: home-screen icon, fast loading, booking flow optimised for phones | Cheapest and fastest; works on Android and iPhone; no store approval |
| **3b. Native app** (v3.1+) | Android first, then iOS, built with React Native (Expo) or Flutter, using the Drupal API from Phase 2 | Push notifications, Play Store / App Store presence, smoother experience |

**App features:** book and reschedule, pay, token status ("you are next in 3"), prescriptions and reports, reminders (follow-ups, medicines), promo codes, clinic directions, call/WhatsApp.

**Prerequisites:** a stable booking API (v2.0–v2.2), OAuth login (Drupal Simple OAuth), Firebase Cloud Messaging for push, Google Play and Apple developer accounts (check current fees), app privacy policy and data-safety forms.

**Repo:** create a separate repo, `rubyhealthcarecenter-app`, that follows the same branching model.

---

## 7. Phase 4 — Growth and marketing (ongoing)

### 7.1 Channels
- **Google Business Profile:** photos, timings, posts, and replies to every review. This is the main source of local patients.
- **Social media:** Instagram, Facebook and WhatsApp Status/Channels for health tips, camp announcements and doctor introductions
- **WhatsApp:** a broadcast list for follow-up reminders and health camp invitations (only patients who opted in)
- **Community:** health camps for gated communities, offices and schools around Gachibowli
- **Referrals:** "refer a friend" codes once the portal is live

### 7.2 Online-booking discount plan (5–10%)
- **Live since v2.12.0:** consultation fee ₹500; online launch offer 10% off for the first 100 patients (once per mobile); promo codes per campaign (10 days by default); referral codes since v2.16.0 (see §5.1b)
- **Original idea:** 10% off the first consultation when booked online through the website or app, or 5% for repeat online bookings
- **How:** promo codes per campaign (e.g. `INSTA10`, `FB10`, `CAMP5`), each tied to UTM links so every booking is traced to its channel
- **Rules:** one use per patient, consultation fee only (not medicines or tests), time-limited, can't be combined with other offers
- **Measure:** cost per booking per campaign, and repeat visits from discounted patients
- **Before launch:** check the wording of medical advertising and discount offers against NMC rules and local regulations with your lawyer. Keep messaging factual, with no claims about outcomes or "best doctor" style language.

### 7.3 Campaign calendar (first 90 days)

| When | Campaign |
|------|----------|
| Opening day | Free sugar, BP and health check-up camp (banner, social post, cards) |
| Weeks 1–4 | Google Business Profile reviews drive; doctor intro posts |
| Portal launch (v2.0) | "Book online, save 10%" campaign with channel promo codes |
| Monthly | One health camp (diabetes, BP, women's health, kids) |
| App launch (v3.x) | "Download the app" campaign with an app-only first-booking offer |

---

## 8. Branching and release strategy

### 8.1 Branches

| Branch | Purpose | Deploys to | Rules |
|--------|---------|-----------|-------|
| `main` | Integration; always deployable | **Staging** `staging.rubyhealthcarecenter.com` on every merge | Merge via PR; CI (tests, phpcs) must pass |
| tag `vX.Y.Z` on `main` | A release | **Production** `rubyhealthcarecenter.com` | Tag only after the merge is confirmed on `main` |
| `feature/<short-name>`, `chore/<short-name>` | One feature or change | Local only | Branch from `main`, PR back to `main` |

Simplified in Dec 2026: there is no `develop` branch; the diagram below shows the original Git Flow idea.

```
main      ──●────────────────●──────────●───────▶  v1.0.0   v1.0.1   v1.1.0
             \              / \        /
release       \   ●──●────●    \      /
               \ /             hotfix
develop  ───●───●──●──●──●──────●──●──────▶
             \     /  \    /
feature       ●──●     ●──●
```

### 8.2 Versioning
- **Semantic versioning** `MAJOR.MINOR.PATCH`, mapped to phases: **1.x** website, **2.x** portal, **3.x** app
- Tags on `main` only (`v1.0.0`); each tag gets GitHub release notes

### 8.3 Pull requests and commits
- Commit messages: `feat: …`, `fix: …`, `docs: …`, `chore: …`, `config: …` (Conventional Commits)
- Every PR needs a description, screenshots for UI changes, exported config (`drush cex`) when Drupal config changed, and passing CI checks
- Never commit secrets: `settings.local.php`, `.env`, database dumps and SSH keys stay out of Git

### 8.4 Environments

| Environment | URL | Source | Data |
|-------------|-----|--------|------|
| Local | `https://ruby.ddev.site` | any branch | Sanitised copy of staging |
| Staging | `https://staging.rubyhealthcarecenter.com` | `main` | Test data only; password-protected |
| Production | `https://rubyhealthcarecenter.com` | tags `v*` | Real data |

**Real patient data never leaves production.** Copies for staging or local use are sanitised (names, phones and records replaced).

---

## 9. Timeline (indicative)

| Period | Focus |
|--------|-------|
| Weeks 1–4 | Phase 1 website → ✅ `v1.0.0`/`v1.0.1` live on 25 Dec 2026 |
| Week 5 | `v1.0.2` patient confirmation email; real clinic content |
| Weeks 5–8 | v2.0 reception and live queue (tokens, vitals, squeeze-ins, collection report) |
| Weeks 9–10 | v2.1 waiting-room monitor, v2.2 doctor desk |
| Weeks 11–14 | v2.3 online booking (guest + email code), v2.4 payments (clinic + gateways as KYC completes); hosting review |
| Weeks 15–18 | v2.5 patient records, v2.6 digital orders (pharmacy, lab, X-ray) |
| Weeks 19–22 | v2.7 Ask Ruby (scripted), v2.8 promotions, v2.9 telecaller |
| Weeks 23–26 | v2.10 ABDM certification and integration; v3.0 PWA |
| Weeks 27–34 | v3.1 Android, then iOS |
| Ongoing | Phase 4 campaigns from opening day |

Dates move with the opening date and how much time is available each week; review the plan monthly.

---

## 10. Budget (known so far)

| Item | Cost | Period |
|------|------|--------|
| Hostinger Premium hosting (48 months) + domain (3 years) | ~$184 paid | Until Dec 2030 (hosting), Dec 2029 (domain) |
| Zoho Mail Lite (1 user, 3 addresses) | $12 / year | Renews 15 Dec 2027 |
| Payment gateway | Per-transaction fee | From Phase 2 |
| SMS (DLT) / WhatsApp Business API | Per message | From Phase 2 |
| App store accounts | Check current Google Play / Apple fees | Phase 3 |
| Possible hosting upgrade (Cloud / VPS) | To be decided | End of v2.0 |
| Printing (banner, cards, Rx pads, receipts) | Local quotes | Before opening |

---

## 11. Risks and mitigations

| Risk | Mitigation |
|------|-----------|
| Website not ready by opening day | Phase 1 scope is fixed; anything extra moves to v1.1 |
| Shared hosting limits (memory, cron, performance) | Build on GitHub, not the server; caching; review a Cloud/VPS move at v2.0 |
| Patient data breach | DPDP practices, roles, private files, encryption, backups, updates within a week of Drupal security releases |
| Payment or SMS setup delays (KYC, DLT) | Start gateway KYC and DLT registration during Phase 1 |
| Discount ads breach medical advertising rules | Legal review of offer wording before campaigns |
| Single developer (bus factor) | README, config in Git, documented deploys, admin access shared with a trusted person |

---

## 12. Decision log

| Date | Decision | Why |
|------|----------|-----|
| 15 Dec 2026 | Hostinger Premium, 48 months | Lowest cost; PHP/MySQL/SSH/Git included |
| 15 Dec 2026 | Zoho Mail Lite (1 user + aliases) | 3 clinic addresses for $12/year |
| 16 Dec 2026 | Website first, portal next | Opening day needs a live site; portal needs time to build safely |
| 16 Dec 2026 | Drupal 11 for website and portal | Team's core expertise; runs on Premium; JSON:API ready for the app |
| 16 Dec 2026 | Git Flow-style branching, semver per phase | Clear separation of staging and production |
| 16 Dec 2026 | PWA before native app | Faster and cheaper; native follows once the API is stable |
| 25 Dec 2026 | Production live on Hostinger: per-item links into `public_html`, Shield on staging only, CSP + security headers, nightly backups, hourly cron | See `docs/PRODUCTION.md` |
| 25 Dec 2026 | Phase 2 order: reception + queue first, then monitor, doctor desk, booking, payments | Run the clinic day from the portal before taking online bookings |
| 25 Dec 2026 | Guest booking plus optional email-code sign-in; SMS/WhatsApp codes after DLT | Ship booking without waiting 1–3 weeks for DLT |
| 25 Dec 2026 | Payments through one gateway-neutral layer: clinic (cash/UPI), Razorpay, Cashfree, PhonePe PG | Keep options open; switch on each gateway as its KYC completes |
| 25 Dec 2026 | Ask Ruby starts as a scripted FAQ | No AI cost or medical-advice risk; AI can be added later |
| Dec 2026 | `main` deploys staging, version tags deploy production; no `develop` branch | One developer; fewer branches to keep in step |
| 1 Jan 2027 | Add the 12 care and growth items in three releases (§5.1b) | Bring patients back, grow bookings, see profit and break-even |
| 1 Jan 2027 | Same after-visit email for everyone; private feedback plus Google review | No review gating |
| 1 Jan 2027 | Vaccination card from the IAP ACVIP 2023 schedule; doctor confirms each dose | Official Indian schedule; reminders only, not advice |
| 1 Jan 2027 | Offers and promo codes don't apply to check-up packages | Packages already have a fixed price |
| 1 Jan 2027 | Telugu, Hindi and Urdu drafts need a native speaker's review | Medical wording must be right |

---

## 13. Open items

- [ ] Clinic phone number and WhatsApp number
- [ ] Opening date and clinic hours (day and evening shifts)
- [ ] Doctors: names, qualifications, registration numbers, active licenses, board certification documents, pediatric scope and photos
- [ ] Verify and approve the exact 15+ years clinical-experience claim before publishing it
- [ ] Final list of services
- [ ] Spelling of the name: "Ruby Health Care Center" (letterhead) vs `rubyhealthcarecenter.com` (domain); pick one for all materials
- [ ] Start KYC with Razorpay, Cashfree and PhonePe PG, and SMS DLT registration (sender ID + templates)
- [ ] Approve the Ask Ruby FAQ answers (timings, fees, test preparation)
- [ ] Staff count for year one, and how doctors are paid (fixed, per consultation, revenue share)
- [ ] Check whether `careers@` / `hr@` aliases fit the Zoho plan; decide Zoho Payroll or the CA for salaries
- [ ] Legal review: offer letter / stamp-paper agreement, privacy policy, discount wording
- [ ] Google Business Profile live, then paste its review link in *Reminders and feedback* settings
- [ ] Doctor to set the check-up packages (contents and prices) and start check-up plans and vaccination cards
- [ ] Native speakers to review the Telugu, Hindi and Urdu drafts (Release 3)
- [ ] Hostinger API token for the deploy cache purge (`HOSTINGER_API_TOKEN`, `HOSTINGER_ACCOUNT`, `SITE_DOMAIN`). Until then, purge the CDN in hPanel after any release that changes the logo, icons, fonts or `sw.js`: Hostinger's CDN keeps those files 7 days whatever the headers say.
- [ ] Razorpay test keys; lab email addresses; ABDM registration
- [ ] Update the staff and technical runbooks for v2.16 and v2.17

For a complete clickable review of the public website and Phase 2 operational roles, open `prototype/index.html` or follow [prototype/README.md](prototype/README.md). The prototype uses sample data and does not perform real identity verification or store patient information.

---

## 14. Where to pick up next

_Update this section at the end of every working session, so work can continue from any computer._

**As of 1 Jan 2027 (late night, v2.20 live)**
- **Production:** tag `v2.20.0`: universal banner and Translate menu, website alerts, one footer, new ruby logo and hero, WCAG 2.2 AA fixes (visible skip link, contrast, 32px alert close, inline form errors with focus on the error list) and an Accessibility page at `/accessibility`.
- **Open branch:** none.
- **Next steps:**
  1. Post real notices under **Administration → Website alerts** (closures, holidays, changed timings).
  2. Ruby, Malan and the doctor read `/te`, `/hi` and `/ur`; wording fixes go into the `.po` files.
  3. Ruby and Malan set up two-step login; doctors when their accounts exist.
  4. On production: packages, check-up plans, vaccination cards; Google review link when the Business Profile is live.
- **How to continue on another computer:** see *Pick up on another computer* in [README.md](README.md). A new computer makes its own local `keys/tfa.key`; never copy a server key.
