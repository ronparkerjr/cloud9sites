# Cloud 9 Sites

Website for cloud9sites.com. Plain HTML, CSS and JavaScript with no build step.

- `index.html`: home page
- `work.html`: full portfolio
- `web-design.html`, `website-redesign.html`, `local-seo.html`, `website-hosting.html`, `google-ads.html`, `app-development.html`: service pages
- `robots.txt`, `sitemap.xml`, `llms.txt`: files for search engines and AI assistants
- `open/`: private dashboard, needs a PHP host such as Hostinger
- `css/style.css`: all styles, with brand colours at the top
- `js/sky.js`: the live cloud sky (WebGL, with a plain gradient fallback)
- `js/main.js`: portfolio flight, before/after, forecast and form

## Contact form

The form posts to FormSubmit, set by `formEndpoint` near the top of `js/main.js`. If a request can't be sent, the page tells the visitor which address to email.

## Search

Every page is open to search engines and names cloud9sites.com as its main address, so the GitHub preview does not compete with it. When a page is added or renamed, update `sitemap.xml` and `llms.txt`.
