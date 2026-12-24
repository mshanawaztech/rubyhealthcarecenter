# Ruby Health Care Center — Project Plan

> End-to-end plan for taking Ruby Health Care Center (OPD clinic, Gachibowli, Hyderabad) from a launch website to a patient portal, a mobile app and a marketing engine for online bookings.
>
> **Owner:** Shahnawaz · **Last updated:** 24 Dec 2026 · **Status:** Phase 0 nearly complete, Phase 1 starting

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
Phase 0  Foundations ............. ✅ nearly done
Phase 1  Launch website (v1.x) ... Drupal 11, ~3–4 weeks   → before opening day
Phase 2  Patient portal (v2.x) ... booking, payments, staff screens, ~8–12 weeks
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
- [ ] SSL active; `http://` and `www.` redirect to `https://rubyhealthcarecenter.com`
- [ ] Forms deliver to Zoho inboxes (test from Gmail and Outlook)
- [ ] Privacy policy, terms and disclaimer published
- [ ] Tested on Android and iPhone, at slow 3G
- [ ] Google Business Profile created and verified (the biggest source of local patients)
- [ ] Sitemap submitted in Google Search Console
- [ ] Analytics and UTM tracking checked
- [ ] Backups confirmed (Hostinger + our own DB dump)
- [ ] QR codes on banner and cards open the live site

**Definition of done:** v1.0.0 tagged, live on production, checklist complete.

---

## 5. Phase 2 — Patient portal (v2.x)

**Goal:** Patients book and pay online; staff run the day from the portal. This turns the prototype's patient, reception, telecaller, doctor and admin views into real features.

### 5.1 Scope by release

| Release | Features |
|---------|----------|
| **v2.0 Booking and live queue** | Doctor and configurable shift availability, 10-patient-per-hour starter capacity per configured doctor pool, online booking, mobile + OTP login, confirmation by SMS/WhatsApp/email, reschedule/cancel, token numbers (`RHC001`) and live queue updates |
| **v2.1 Reception and check-in** | Day queue, check-in with vitals (BP, pulse, temperature °C, weight, SpO₂), walk-in registration, ID-assisted patient matching, squeeze-in support, no-shows, payment collection and daily collection report |
| **v2.2 Waiting-room monitor** | Full-screen live monitor for clinic TV/tablet: first name + surname/initial + token number, now serving, next and waiting sections, reconnection state and privacy-safe display |
| **v2.3 Payments** | Online payment (UPI, card) via an Indian payment gateway, receipts, refunds |
| **v2.4 Doctor desk** | Doctor queue with "call next", patient history, digital prescription on the clinic letterhead, follow-up dates |
| **v2.5 Patient records** | Patient profile, prescriptions, lab report uploads, receipts, family members |
| **v2.6 Digital orders** | Doctor issues structured prescriptions, lab test orders and X-ray requests; digitally signed document on the letterhead with registration number and verification QR; patient chooses a pharmacy, lab or X-ray centre and consents per share; partners work orders through a secure expiring link; labs and imaging centres upload results back; doctor results inbox; consent and sharing log |
| **v2.7 Clinic assistant ("Ask Ruby")** | Chat on the website and patient app for timings, fees, booking, test preparation and reading a prescription; no diagnosis or doses; emergency words answered with 108/112 |
| **v2.8 Promotions** | Promo codes and first-visit discounts (see section 7), referral tracking |
| **v2.9 Telecaller** | Phone booking console, UPI payment links, call log, follow-up reminders |
| **v2.10 ABDM** | Register as a Health Information Provider so prescriptions and reports also reach the patient's ABHA app; exchange reports with ABDM-connected labs |

#### Digital orders rules (v2.6)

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

### 5.2 Technical approach
- Built as **custom Drupal modules** (`ruby_booking`, `ruby_queue`, `ruby_identity`, `ruby_payments`, `ruby_prescription`, `ruby_orders`, `ruby_assistant`, `ruby_promo`), with roles for Patient, Receptionist, Telecaller, Doctor and Admin
- **API-first:** every booking and queue action is exposed through server-validated Drupal controllers/JSON:API or REST, so the monitor and future mobile app use the same backend
- Queue entities and events are the source of truth. Reception and doctor actions append auditable state changes instead of overwriting history silently.
- The waiting-room monitor uses live queue snapshots through a WebSocket/SSE bridge or low-latency server polling for the MVP; the monitor is read-only and never exposes medical details.
- Identity scanning is HTTPS-only, OCR-assisted and receptionist-confirmed. It is not used for Aadhaar authentication or stored as a substitute for consent/legal identity processes.
- Payment gateway: compare Razorpay, PhonePe PG and Cashfree on fees, UPI support and settlement time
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
- **What:** 10% off the first consultation when booked online through the website or app (₹300 → ₹270), or 5% for repeat online bookings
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
| `main` | Production code, always releasable | **Production** `rubyhealthcarecenter.com` | Protected; merge only from `release/*` or `hotfix/*` via PR; every merge is tagged |
| `develop` | Integration of finished features | **Staging** `staging.rubyhealthcarecenter.com` | Protected; merge via PR; CI must pass |
| `feature/<short-name>` | One feature or change, e.g. `feature/doctor-profiles` | Local only | Branch from `develop`, PR back to `develop` |
| `release/<x.y.z>` | Stabilise a release: final fixes, content, version bump | Staging | Branch from `develop`; merge to `main` (tag) and back to `develop` |
| `hotfix/<x.y.z>` | Urgent production fix | Production | Branch from `main`; merge to `main` (tag) and back to `develop` |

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
| Staging | `https://staging.rubyhealthcarecenter.com` | `develop` / `release/*` | Test data only; password-protected |
| Production | `https://rubyhealthcarecenter.com` | `main` (tags) | Real data |

**Real patient data never leaves production.** Copies for staging or local use are sanitised (names, phones and records replaced).

---

## 9. Timeline (indicative)

| Period | Focus |
|--------|-------|
| Weeks 1–4 | Phase 1 website → `v1.0.0` before opening day |
| Weeks 5–8 | v2.0 booking + v2.1 reception |
| Weeks 9–12 | v2.2 waiting-room monitor, v2.3 payments, v2.4 doctor desk |
| Weeks 13–16 | v2.5 patient records, v2.6 digital orders (pharmacy, lab, X-ray); hosting review |
| Weeks 17–20 | v2.7 clinic assistant, v2.8 promotions, v2.9 telecaller |
| Weeks 21–24 | v2.10 ABDM certification and integration; v3.0 PWA |
| Weeks 25–32 | v3.1 Android, then iOS |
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

---

## 13. Open items

- [ ] Clinic phone number and WhatsApp number
- [ ] Opening date and clinic hours (day and evening shifts)
- [ ] Doctors: names, qualifications, registration numbers, active licenses, board certification documents, pediatric scope and photos
- [ ] Verify and approve the exact 15+ years clinical-experience claim before publishing it
- [ ] Final list of services
- [ ] Spelling of the name: "Ruby Health Care Center" (letterhead) vs `rubyhealthcarecenter.com` (domain); pick one for all materials
- [ ] Start payment gateway KYC and SMS DLT registration
- [ ] Legal review: offer letter / stamp-paper agreement, privacy policy, discount wording

For a complete clickable review of the public website and Phase 2 operational roles, open `prototype/index.html` or follow [prototype/README.md](prototype/README.md). The prototype uses sample data and does not perform real identity verification or store patient information.
