# Zivra Booking

Appointment booking plugin for WordPress clinics, by Zivra Digital.

- Services, doctors, opening hours, closed days
- Live free times, no double bookings
- Email confirmations, reminders, move and cancel emails
- No-login "manage booking" link for patients
- Staff dashboard, calendar, CSV export
- Shortcodes `[zivra_booking]`, `[zivra_manage]` and an Elementor widget

## Releasing an update
1. Raise the version in `zivra-booking.php` (the `Version:` header and `ZB_VERSION`).
2. Add a line under `== Changelog ==` in `readme.txt`.
3. Push to `main`.

Client sites read the version from `main`, show "Update available" within 6 hours
(or straight away with "Check for updates" on the Plugins page), and install it from the branch zip.
Only push to `main` when the code is ready for every client.
