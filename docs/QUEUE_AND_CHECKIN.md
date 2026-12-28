# Phase 2 Queue and Check-In Design

## Product goal

Reduce waiting uncertainty for OPD patients and give reception staff one live view for booked and walk-in patients.

## Initial rules

- A doctor/hour booking pool starts with configurable capacity.
- The initial clinic limit is 10 booked patients per doctor-hour, but an administrator or reception lead may change it for each doctor and time period.
- Online appointments and walk-ins share the same queue workflow.
- Reception may add a walk-in to the end of the current queue as a squeeze-in.
- Every squeeze-in, reschedule, cancellation and no-show change is audited.
- Staff see the full queue; the waiting-room monitor shows only the token, first name and surname initial or last name as configured.
- The public monitor is not a public medical record screen.

## Patient and booking states

`Booked -> Arrived / Check-in -> Waiting -> Called -> With Doctor -> Completed` with `Cancelled`, `No-show` and `Squeeze-in` exceptions.

## Token format

- Tokens use a clinic-day prefix and number: `RHC001`, `RHC002`, and so on.
- Token numbers reset each clinic day.
- The display may show `First name + surname initial + RHC001`.
- The staff queue may show additional matching and contact details needed for verification.

## Identity verification

The reception workstation should support:

1. Manual entry of name and phone number.
2. A camera-backed identity scanner for Aadhaar, DL, Voter ID, PAN or another valid photo ID.
3. OCR-assisted field extraction with staff confirmation.
4. Manual entry for old, different-format or unreadable IDs.
5. Matching against an existing patient profile or creation of a new walk-in profile.

The Phase 2 MVP stores only the minimum identity and patient fields required for clinic operations. The implementation must not photograph or retain an identity document merely to fill fields unless a documented legal/clinical reason exists and consent is captured. Aadhaar or PAN numbers should not be printed on the public monitor or exposed in normal staff exports.

A staff member verifies identity, and the system records:

- patient profile ID
- ID type used
- last four digits or another masked reference, if legally suitable
- verification result and timestamp
- name used for matching
- staff user who performed verification

Do not use identity data to decide queue priority. Queue priority is based on booked arrival, walk-in arrival and documented clinical escalation rules.

## Waiting-room monitor

- Full-screen, read-only page for a clinic television or tablet.
- Live updates through WebSocket/push or low-latency server polling.
- Clear sections for `Now serving`, `Next`, and `Waiting`.
- Clinic branding and accessibility-friendly large text.
- Optional audio announcement controlled by reception.
- Offline fallback page and reconnection indicator.
- No patient phone number, diagnosis, vitals or full ID number.

## Real-time queue architecture

- Drupal remains the system of record.
- Reception actions update booking and queue entities.
- Queue events are written to an append-only audit log.
- A queue snapshot is published for the monitor.
- Live updates may use a Drupal SSE/WebSocket bridge, Redis/pub-sub, or short-polling for the MVP.
- Duplicate check-in and stale monitor updates must be prevented through server-side validation.

## Roles

- **Patient:** book, reschedule, cancel and view own booking.
- **Receptionist:** register walk-ins, scan/manual-match identities, check in patients, adjust queues and record vitals/payments.
- **Doctor:** view patient queue, call next and complete visits.
- **Telecaller:** find and update patient appointments with an appropriate audit trail.
- **Admin:** configure doctors, shifts, hourly limits, queue rules and reports.

## Capacity rules

- Capacity is configurable independently by doctor, date and hourly period.
- An optional recurring weekly doctor roster can define which doctor accounts cover each shift. When enabled, only active doctor accounts assigned to that weekday and shift count toward capacity.
- Approved staff leave removes that doctor from roster capacity for each leave date. If no doctor remains, the shift has zero capacity, reception cannot add patients to it, and the public wait line shows the shift as unavailable.
- Clinic-wide holidays close all shifts for the configured date.
- Default seed values may be 10, 8 or another local clinic limit.
- Over-capacity online booking is rejected unless an authorised staff override is permitted.
- Squeeze-in actions place the patient in the configured reception queue, not ahead of already waiting patients, unless a documented clinical or manual priority rule applies.
- No-shows must be released from capacity and optionally offered to waiting walk-ins.

The current roster and leave implementation does not yet close existing online bookings or notify affected patients; those depend on the booking workflow being introduced in a later release.

## Staff attendance

- Staff check in and out using an authenticated account and a rotating clinic QR code. Tokens are signed with Drupal's hash salt, expire after a short window, and contain no patient or staff data.
- The kiosk refreshes the QR code every 2½ minutes. A check-out cannot be recorded until at least 15 minutes after check-in.
- Staff may request a correction for a previous clinic date; a manager must approve or reject it. The system retains the original punch values and reviewer for audit.
- Attendance timestamps use the clinic timezone. Staff should not include patient details in correction reasons.

## Additional MVP safeguards

- OTP or mobile verification for online booking.
- Duplicate patient detection by phone, name and date of birth or identity reference.
- Privacy consent before opening or creating a patient profile.
- HTTPS-only camera and scanner access.
- Session timeout on reception and doctor workstations.
- Role-specific permissions and audit logging.
- Database and private-file backups.
- Staging uses synthetic identities only.
- Monitoring, queue drift alerts and queue restore procedure.

## Definition of done for the queue MVP

- A patient can book a slot within configured hourly capacity.
- Reception can register a walk-in and squeeze them into the live queue.
- Reception can verify or manually match identity details.
- Check-in changes are visible immediately on the waiting-room monitor.
- Staff can call, hold, return, no-show and complete a patient.
- Token numbers and queue reports match the source database.
- Personal identity and medical details are absent from the public monitor.
