# Sign-in panel photo

`sign-in-products-*.avif` and `sign-in-products-*.webp` are the default photo of the panel beside the sign-in, register, password reset, email check and two-factor forms in the Default Theme (`themes/default/views/account/auth/partials/panel.blade.php`).

The photo (a navy wall with a knitted sweater, headphones, a notebook and a gift box) is an image generated for Agovena in December 2026. It shows no real people, brands or third-party products, and no rights of third parties apply. It ships under the license of this repository, like the rest of the Default Theme.

## Files

One 1536 x 1024 source, exported in four widths (480, 768, 1024 and 1536 px) as AVIF (quality 60) and WebP (quality 80). The panel picks a width with `srcset` and `sizes`; WebP is the fallback `src`. The products sit right of centre in the upper half, so the Theme keeps them in view with `object-position: 85% 72%` (tall desktop panel and wide phone banner).

Merchants choose their own photo in the Customizer (Footer, catalog and sign-in, Sign-in pages). Without a photo, or with the "Dark panel" style, the panel shows its texts on the ink colour.
