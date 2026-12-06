# Zivra Booking

Appointment booking plugin for WordPress clinics, by Zivra Digital.

- Services, doctors, opening hours, closed days
- Live free times, no double bookings
- Email confirmations, reminders, move and cancel emails
- No-login "manage booking" link for patients
- Staff dashboard, calendar, CSV export
- Shortcodes `[zivra_booking]`, `[zivra_manage]` and an Elementor widget

## Releasing an update
1. Raise the version in `zivra-booking.php` (header and `ZB_VERSION`).
2. Zip the `zivra-booking` folder as `zivra-booking.zip`.
3. Publish a GitHub release tagged `v<version>` with the zip attached.

Sites check for updates every 6 hours (or use "Check for updates" on the Plugins page).
