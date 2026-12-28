# Cloud 9 Sites

Website for cloud9sites.com. Plain HTML, CSS and JavaScript with no build step.

- `index.html`: home page
- `work.html`: full portfolio
- `css/style.css`: all styles, with brand colours at the top
- `js/sky.js`: the live cloud sky (WebGL, with a plain gradient fallback)
- `js/main.js`: portfolio flight, before/after, forecast and form

## Contact form

No form service is connected yet, so the form opens the visitor's email app addressed to `CONFIG.email` in `js/main.js`. To connect FormSubmit, set `formEndpoint` in the same place to `https://formsubmit.co/ajax/` followed by your FormSubmit private code.

## Going live on cloud9sites.com

1. Delete the `<meta name="robots" content="noindex">` line from `index.html` and `work.html`.
2. Add the domain under Settings > Pages > Custom domain, or upload these files to your web host.
3. Send a test request through the form. If you use FormSubmit, it may ask you to activate the new domain first.
