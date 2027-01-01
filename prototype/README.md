# Ruby Health Care Center — Interactive Prototype

Open `index.html` directly in a browser or serve the repository root locally:

```bash
cd rubyhealthcarecenter
python3 -m http.server 8080
```

Then visit `http://localhost:8080/prototype/`.

## Included views

- Public website with General Medicine and Pediatric OPD services
- Patient booking for general medicine, pediatric and chronic-care follow-up: book as a guest or sign in with an email code, then pay at the clinic or online (Razorpay, Cashfree or PhonePe), with the confirmation email shown
- Website call-back form showing both emails: the clinic copy and the patient's confirmation (v1.0.2)
- Reception check-in and live queue
- Walk-in / squeeze-in registration
- Aadhaar, DL, Voter ID, PAN or other photo-ID scanner flow
- Doctor queue and visit desk
- Telecaller booking console
- Admin capacity and collection dashboard, with the daily collection split by cash, desk UPI and each online gateway
- Full-screen waiting-room monitor

## Prototype behavior

This is a front-end-only demonstration with sample data. It can demonstrate navigation, slot capacity, check-in, squeeze-in queue updates and waiting-room display updates, but it does not perform real identity verification or store patient data.

The monitor intentionally displays only a token and the patient's first name plus surname initial. Production implementations must enforce privacy, consent, access control and audit requirements defined in `docs/QUEUE_AND_CHECKIN.md`.
- Doctor desk: prescriptions, lab test orders and X-ray requests, preview on the letterhead with a verification QR, sign and issue, results inbox
- Patient app: prescriptions and orders with status, send to a pharmacy, lab or X-ray centre of the patient's choice with consent, or keep it personally
- Partner view: what a pharmacy, lab or X-ray centre sees through its secure link; mark received and ready, upload results
- Admin: partner directory and the consent and sharing log
- "Ask Ruby" clinic assistant (scripted in the prototype): timings, fees, booking, test preparation, reading a prescription, emergency guidance; no diagnosis or doses
- Staff app: QR check-in and check-out, my roster, leave requests, payslips, registrations and certificate expiry
- HR and payroll: today's attendance, approvals (doctor leave closes booking slots and emails patients), weekly roster, payroll handoff to Zoho Payroll with three doctor pay models, compliance tracker, joining and exit with one-click access removal
- Careers: public job board, application with CV and retention consent, hiring pipeline, interview invitations and offer letters from careers@
- Care and growth (`#care`, added 1 Jan 2027): the 12 additions with their release status: email reminders and the live "your turn" link, after-visit feedback and Google review (no review gating), referral codes, profit and break-even with the expense log, BP and sugar chart with check-up recall, children's vaccination card (IAP 2023), health check-up packages, two-step staff login, and Telugu/Hindi/Urdu draft text
- Messages: every clinic address (appointments@, info@, accounts@, careers@) in one inbox and outbox, each message filed against its patient, booking, applicant or staff member
