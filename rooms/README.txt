WEDDING ROOM SIGN-UP: SETUP
===========================

What is in this folder
  index.html   The page guests see.
  admin.php    Your private page: invites, QR codes, requests, "Mark paid".
  api.php      Used by index.html. Guests never open it directly.
  lib.php      Shared code.
  config.example.php   Settings template. Copy it to config.php and edit that.
                       (config.php holds your admin password and is not kept in git.)
  .htaccess    Stops the folder being listed and blocks config.php and lib.php.
  data/        Where invites and requests are stored. Blocked from the web.

Steps
  1. Copy config.example.php to config.php, open config.php in a text editor
     and fill in every line marked CHANGE:
     an admin password (8+ characters), your email, the nightly rate, your
     Venmo username and/or Zelle email or phone.
  2. Upload the whole wedding_rooms folder to the server (including the two
     .htaccess files, which may be hidden on a Mac: press Cmd+Shift+. in Finder).
  3. Make sure the server can write to the data folder (permissions 755 is
     normally right; use 775 if admin.php says the data folder is not writable).
  4. Open  <your address>/admin.php  and sign in with the password you chose.
  5. Press "Send me a test email". If it does not arrive, check spam, then
     change from_email in config.php to a real mailbox on the site's domain.
  6. Add invites (one guest per line). Each guest gets a code, a link and a QR code.
  7. Send each guest their link, or print the QR codes.

How it works for a guest
  They open their link (or type their code), choose nights, and press Reserve.
  You both get an email with the details and how to pay by Venmo or Zelle.
  When the money arrives, you press "Mark paid" in admin.php, and you both
  get a confirmation email.

Moving it to another location
  The folder is self-contained and does not know its own address, so it can be
  moved, renamed, or put on a different server.
  1. In admin.php press "Backup (JSON)" first, as a safety copy.
  2. Copy the WHOLE folder to the new place, including data/ (that is where the
     invites and requests live) and both .htaccess files.
  3. Open admin.php at the new address and sign in once. From then on, links,
     QR codes and emails use the new address.
  4. Links and QR codes you already sent point to the OLD address. Either leave
     a redirect there or send guests the new links. Their codes stay the same,
     and typing the code on the new page always works.
  5. On a different domain, change from_email in config.php to an address on
     that domain and press "Send me a test email".
  The new server needs PHP 7.3 or newer and the ability to send email. The
  .htaccess files only work on Apache; on other servers the data file is still
  unreadable from the web, but ask the host to block the data folder as well.

Good to know
  * Venmo and Zelle cannot tell a website that a payment arrived, which is
    why "Mark paid" is a button you press.
  * A guest marked "hotels only" sees just the public_hotels list from
    config.php, never the offer or the price.
  * A guest can change their nights until you mark them paid.
  * "Backup (JSON)" in admin.php downloads everything; do that now and then.
  * Written for PHP 7.3 or newer.
