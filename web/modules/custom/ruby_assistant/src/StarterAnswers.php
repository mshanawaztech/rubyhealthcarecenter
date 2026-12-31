<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant;

/**
 * The answers Ask Ruby starts with. The clinic reviews and edits them.
 *
 * [address], [phone], [whatsapp], [email], [hours], [fee] and [book] are
 * filled from Clinic details and Ask Ruby settings. An answer that needs a
 * detail not filled in yet is not shown, so nothing half-empty reaches
 * patients.
 */
final class StarterAnswers {

  /**
   * Question, words people might use, answer.
   *
   * @return array<int, array{0: string, 1: string, 2: string}>
   *   The starter answers, in display order.
   */
  public static function list(): array {
    return [
      [
        'Where is the clinic?',
        'where, address, location, located, directions, reach, map, landmark',
        'Ruby Health Care Center is at [address].',
      ],
      [
        'What are your OPD timings?',
        'timing, timings, hours, open, opening, close, closing, time, morning, evening, today',
        'Our OPD hours: [hours].',
      ],
      [
        'What is your phone number?',
        'phone, number, call, mobile, contact number, telephone',
        'You can call the clinic on [phone].',
      ],
      [
        'Can I message you on WhatsApp?',
        'whatsapp, message, chat',
        'Yes, you can WhatsApp the clinic on [whatsapp]. Please do not send medical reports or photos of symptoms; the doctor will see them at your visit.',
      ],
      [
        'How do I contact the clinic?',
        'contact, email, reach you, get in touch, call back, callback',
        'Email us at [email], or use the call-back form on the Contact page and we will call you.',
      ],
      [
        'What is the consultation fee?',
        'fee, fees, charges, cost, price, how much, consultation fee, payment',
        'The consultation fee is [fee]. You can pay at the clinic by cash, UPI or card.',
      ],
      [
        'How do I see a doctor?',
        'appointment, book, booking, slot, walk in, walk-in, token, see a doctor, consult',
        'Walk in during OPD hours and the reception desk gives you a token number; the waiting-room screen shows when it is your turn. When online booking is open, Book online appears in the website menu.',
      ],
      [
        'Can I book online?',
        'book online, online booking, reserve, book a slot',
        'Yes. Use [book] to pick a day and shift. You get an email with your booking reference.',
      ],
      [
        'How do I change or cancel my booking?',
        'cancel, change, reschedule, my booking, my bookings, booking reference',
        'Use Change or Cancel in your booking email, or open My bookings on this website and enter the code we email you.',
      ],
      [
        'Do I need to fast before a blood test?',
        'fasting, fast, empty stomach, blood test, sugar test, lipid, cholesterol, before test',
        'Some tests, such as fasting blood sugar or a lipid profile, usually need 10 to 12 hours without food; plain water is fine. Follow the instructions on your order slip or from the doctor, because tests differ.',
      ],
      [
        'How do I see my prescription on my phone?',
        'prescription, prescription link, code, rx, lost prescription, online prescription',
        'After your consultation the clinic can send you a secure link. It opens with the 6-digit code printed on your prescription. Lost the code? Ask at reception for a reprint.',
      ],
      [
        'How do lab tests and X-rays work?',
        'lab, laboratory, x-ray, xray, scan, report, results, test results, share',
        'Take the printed order slip to any lab you like. Or, with your agreement, the clinic sends the order to a lab or X-ray centre you choose; your results then come back to the doctor. The clinic does not recommend any lab and takes no referral fees.',
      ],
      [
        'How can someone check my prescription is genuine?',
        'genuine, verify, real, fake, qr, qr code, pharmacy check',
        'Every printed prescription has a QR code. A pharmacist can scan it to see that the clinic issued it, with the doctor, registration number and date. It never shows medical details.',
      ],
      [
        'How do I get a copy of my data, or ask to delete it?',
        'my data, privacy, delete my data, copy of records, my records, personal data, correct my details',
        'Ask at the reception desk. We record your request and reply within 30 days. You can also email [email].',
      ],
      [
        'Is this an emergency clinic?',
        'emergency, ambulance, casualty, urgent, 24 hours, night',
        'We are an outpatient (OPD) clinic, not an emergency hospital. In an emergency, call 108 for an ambulance or 112, or go to the nearest hospital emergency department.',
      ],
      [
        'Are you hiring?',
        'job, jobs, career, careers, vacancy, vacancies, hiring, work with you',
        'When we have openings they are listed on the Careers page of this website, where you can apply online.',
      ],
    ];
  }

}
