# Ruby Health Care Center — Interactive Prototype

Open `index.html` directly in a browser or serve the repository root locally:

```bash
cd rubyhealthcarecenter
python3 -m http.server 8080
```

Then visit `http://localhost:8080/prototype/`.

## Included views

- Public website with General Medicine and Pediatric OPD services
- Patient booking for general medicine, pediatric and chronic-care follow-up
- Reception check-in and live queue
- Walk-in / squeeze-in registration
- Aadhaar, DL, Voter ID, PAN or other photo-ID scanner flow
- Doctor queue and visit desk
- Telecaller booking console
- Admin capacity and collection dashboard
- Full-screen waiting-room monitor

## Prototype behavior

This is a front-end-only demonstration with sample data. It can demonstrate navigation, slot capacity, check-in, squeeze-in queue updates and waiting-room display updates, but it does not perform real identity verification or store patient data.

The monitor intentionally displays only a token and the patient's first name plus surname initial. Production implementations must enforce privacy, consent, access control and audit requirements defined in `docs/QUEUE_AND_CHECKIN.md`.
