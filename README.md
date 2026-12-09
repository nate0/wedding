# Nate & Kerry wedding site

- `public/` is the website. Anything pushed to `main` is published to nateandkerry.wedding automatically (see the Actions tab).
- `public/site-content.js` holds the text: date, schedule, transportation, photos, hotels, questions. `saveTheDate: true` at the top keeps the site in save-the-date mode.
- `public/private-content.php` holds invitation-only activities (the rehearsal dinner).
- Guests, admins and RSVPs are **not** in this repository. They live in `data/` on the server and are managed at `/admin`. Back that folder up now and then.
- `server/setup-server.sh` is the one-time server setup script.

Publishing needs two repository secrets: `DEPLOY_HOST` (the server's IP) and `DEPLOY_KEY` (the private deploy key).
