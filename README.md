# Cloud 9 Sites

Website for cloud9sites.com. Plain HTML, CSS and JavaScript with no build step.

- `index.html`: home page
- `work.html`: full portfolio
- `css/style.css`: all styles, with brand colours at the top
- `js/sky.js`: the live cloud sky (WebGL, with a plain gradient fallback)
- `js/main.js`: portfolio flight, before/after, forecast and form

## Connect the contact form

Open `js/main.js`. In `CONFIG` at the top, set `formEndpoint` to `https://formsubmit.co/ajax/` followed by the private code from the FormSubmit activation email. Use the code, not an email address, because this repo is public. Until then, the form opens the visitor's email app addressed to `CONFIG.email`.

## Going live on cloud9sites.com

1. Delete the `<meta name="robots" content="noindex">` line from `index.html` and `work.html`.
2. Add the domain under Settings > Pages > Custom domain, or upload these files to your web host.
3. Set up the form as above and send a test request.
