=== Zivra Booking ===
Contributors: zivradigital
Plugin URI: https://zivradigital.com/zivra-booking
Author URI: https://zivradigital.com
Tags: appointments, booking, dentist, clinic, scheduling
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Appointment booking built for clinics. Patients book a real free slot in four taps, your team runs the day from one screen.

== Description ==

Zivra Booking turns any WordPress page into a booking desk that is open all night. It was built by [Zivra Digital](https://zivradigital.com) for dental and medical practices that were losing appointments to voicemail, so every screen is written for patients and reception staff rather than for developers.

**The whole booking on one page**

Treatment, doctor, day and time, details: four numbered sections on a single page, with a running summary beside them that fills in as the patient chooses. Nothing is hidden behind a next button, so changing the treatment or the doctor is one tap, not a restart. Free times come straight from the diary and taken times are shown greyed out, so nobody wonders why 10:15 disappeared. On a phone the summary sits at the top and the sections stack.

**No patient logins, ever**

Every confirmation email carries a private link. From that link a patient can see the booking, move it to another free time, or cancel it, with no password to forget and no account for you to support. You decide how close to the appointment they are still allowed to change it.

**Double bookings are blocked at the database**

Two people tapping the same 09:00 is the normal case, not the edge case. Zivra Booking takes a lock before it writes, re-checks the slot afterwards, and tells the second patient to pick another time instead of quietly overbooking your dentist.

**One screen for the front desk**

Today, the next seven days, anything waiting for approval, and who booked in this week, all on the first screen. Open a booking to see the patient in full, move it to another time (the patient is emailed automatically), mark attended or no-show, or keep private staff notes that patients never see. There is a week calendar, a form for phone and walk-in bookings, search and filters, and CSV export for your own records.

**Email that sounds like your clinic, and actually arrives**

Confirmations, "we have your request", reminders, moved, cancelled, and an alert to the clinic inbox. Every template is editable and uses your clinic name and colours.

Mail sent straight from a web server usually lands in spam, so Zivra Booking can send through the practice's own mailbox instead (SMTP), which needs no new account and no extra plugin, or through the Resend API when the practice has no mailbox of its own. The test button tells you which route was used and, when something is wrong, what the mail server actually said. Reminders run on a schedule and are sent once, never twice.

**Set up without a developer**

Opening hours per weekday, lunch breaks, holidays and date ranges, slot length, buffer between patients, minimum notice, how far ahead people may book, instant confirmation or manual approval, which fields the form asks for, consent text and privacy link, plus your brand colour and corner radius.

**Doctors, not "resources"**

Add each doctor with a photo, role, the treatments they do, their own hours and their own days off. Patients can pick a doctor or let the clinic choose whoever is free. Reception gets a "Clinic staff" role that can run the diary without touching the rest of WordPress.

**Fits the site you already have**

Drop in the `[zivra_booking]` shortcode, or use the Zivra Booking widget if you build with Elementor. It takes your colours from the settings screen, so it looks like part of the site and not like a plugin.

= Shortcodes =

* `[zivra_booking]` — the booking form
* `[zivra_booking service="checkup"]` — start on a chosen treatment
* `[zivra_booking staff="3"]` — one doctor only
* `[zivra_manage]` — the page a patient's private link opens

= Updates =

Zivra Booking updates itself from its own repository, the same way any other plugin updates: WordPress tells you a new version is ready, and "Enable auto-updates" works as usual.

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/`, or install the zip from Plugins → Add New → Upload, then activate it.
2. Go to **Bookings → Settings** and fill in the Practice tab: clinic name, address, phone, booking reference prefix.
3. On the **Opening hours** tab set your week, lunch breaks and holidays. On **Booking rules** set slot length, notice and how far ahead patients may book.
4. Go to **Bookings → Services** and add your treatments with a length and, if you show them, prices.
5. Go to **Bookings → Doctors** and add each doctor with a photo and the treatments they do.
6. Create a page called "Book online", add the `[zivra_booking]` shortcode or the Elementor widget, and publish it.
7. On the **Emails** tab send yourself a test email, then make one test booking from the live page to see the whole journey.

== Frequently Asked Questions ==

= Do patients need an account? =

No. They book with their name, email and phone. The confirmation email holds a private link they use to move or cancel, so there is nothing to log in to and no password to reset.

= Can two patients book the same slot? =

No. The slot is locked while the booking is written and checked again straight after. The second patient is asked to choose another time.

= Can each doctor have different hours? =

Yes. A doctor can use the clinic hours or their own, and can have their own days off. A treatment only offers the doctors who actually do it.

= Does it work with my theme or page builder? =

Yes. It is a shortcode plus an Elementor widget, and it takes its colours and corner radius from the settings screen, so it follows the design of the site.

= Will reminder emails arrive? =

Reminders go out on a schedule a set number of hours before the appointment, once per booking. For delivery you can count on, set the Emails tab to send through the practice's own mailbox (SMTP) or through Resend, and run a real cron job on the server rather than relying on site visits.

= We have no email address on our domain. What then? =

Use the Resend option. It needs no mailbox: you verify the domain once with three DNS records and the site sends as bookings@yourpractice.co.uk. Put the address people should reply to in "Replies go to", even if that is a different inbox.

= What happens to my bookings if I remove the plugin? =

They stay in the database, so nothing is lost by deactivating. Data is only deleted if you explicitly turn that on before uninstalling.

== Screenshots ==

1. The booking page: numbered sections, free and already-booked times, and a running summary of the appointment.
2. Choosing a treatment and a doctor, with photos and what each one does.
3. The front desk dashboard: today, the week ahead, and anything waiting for approval.
4. One booking in full, with move, attended, no-show and private staff notes.
5. The week calendar.
6. Settings: opening hours, booking rules, emails and brand colours.

== Changelog ==

= 1.0.6 =
* New: send through the practice's own mailbox (SMTP). Host, port, address and password live on the Emails tab, so no separate mail plugin is needed, and one switch sends every email from the site the same way.
* New: a "Replies go to" address, for practices that send from one address and read another.
* The test email now names the route it used and repeats what the mail server said when it refuses.
* Fixed: the admin "move booking" time list no longer offers times that are already taken.

= 1.0.5 =
* Fixed: some themes repainted every button on hover, which turned treatment and time buttons an unrelated colour with unreadable text. The booking form now holds its own colours in every state and only ever uses the brand colour set in Settings → Look.
* The plugin banner leaves room for the title WordPress prints over it, and follows the Zivra Digital graphite and amber palette.

= 1.0.4 =
* The booking form is now one page: four numbered sections with a live "Your booking" summary beside them, instead of a step-by-step wizard.
* Treatments are compact chips showing length and price; the doctor list sits right under them.
* The summary moves to the top and the sections stack on narrow screens, including inside a narrow theme column.

= 1.0.3 =
* Booking form: times that are already booked are shown greyed out and marked "Booked" instead of disappearing, with a small key explaining free, chosen and booked.
* Booking form: softer cards, clearer chosen states, calmer spacing.
* Admin: the single booking screen has been rebuilt around the patient, with a large name, status, reference, tap-to-call and tap-to-email, the appointment time in full, and private notes kept apart from what the patient wrote.
* Admin: "Booked on" now shows in the clinic's own timezone.
* Plugin listing and "View details" rewritten, with banner, icon and screenshots.

= 1.0.2 =
* The "Enable auto-updates" switch now shows on the Plugins page straight away.

= 1.0.1 =
* Updates straight from the repository: push a higher version and sites offer the update.
* Three demo doctors with photos are added even when a zip replaces an older copy.
* "Staff" is now called "Doctors" throughout.

= 1.0.0 =
First version.
