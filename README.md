# Nate & Kerry wedding

Three separate things live here.

**Guests only ever see the wedding website (`invitation/`).** The tracker is a private planning tool for Nate and Kerry.

## `invitation/` — the wedding website (nateandkerry.wedding)

- `invitation/public/` is the website. Anything pushed to `main` under this folder is published to nateandkerry.wedding automatically (see the Actions tab).
- `invitation/public/site-content.js` holds the text: date, schedule, transportation, photos, hotels, questions. `saveTheDate: true` at the top keeps the site in save-the-date mode.
- `invitation/public/private-content.php` holds invitation-only activities (the rehearsal dinner).
- Guests, admins and RSVPs are **not** in this repository. They live in `data/` on the server and are managed at `/admin`. Back that folder up now and then.
- `invitation/server/setup-server.sh` is the one-time server setup script.

Publishing needs two repository secrets: `DEPLOY_HOST` (the server's IP) and `DEPLOY_KEY` (the private deploy key).

## `tracker/` — the Wedding Tracker (private planning tool, never shown to guests)

Guests, hotels and houses, beaches, connections and sorting guests into rooms, with cloud saving and full or partial access. A single-file app that signs in and stores data through the shared Firebase project `nate-s-apps`.

- `tracker/wedding_tracker.html` is the app; `tracker/wedding_tracker_firestore_rules.txt` holds its Firestore rules.
- It is **not** published by this repository. It is deployed by hand to n-l-a.net: upload the changed file, hard-refresh, and check the build marker.
- Moved here from the `nla-apps` repository (previously `wedding/`).

## `rooms/` — the guest room sign-up site

Guests sign up for rooms with an invite code and pay back by Venmo or Zelle. A small PHP site; see `rooms/README.txt`.

- Copy `rooms/config.example.php` to `config.php` on the server. The real `config.php` (admin password) and the guest data in `rooms/data/` are never committed.
- It is **not** published by this repository. It is deployed by hand to n-l-a.net.
- Moved here from the `nla-apps` repository (previously `wedding/wedding_rooms/`).
