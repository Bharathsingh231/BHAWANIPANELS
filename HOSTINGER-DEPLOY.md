# Bhawani Panels — Hostinger Deployment & Owner Guide

## 1. Change Your Admin Password First
Before uploading to Hostinger, open `public/api/admin.php` and update:
- `$ADMIN_PASSWORD` (default: `bhawani2026`)
- `$TOKEN_SECRET` (any long random string)

*(You can also set your real WhatsApp number, showroom address, and business hours inside `public/data/site-config.json` or update them later inside `/admin/` once live.)*

## 2. Build the Static Export
Run:
```bash
npm run build
```
This outputs the complete Hostinger-ready website inside the `out/` folder, including:
- All static frontend pages (`index.html`, `collections/`, `product/`, `cart/`, `visualiser/`, `calculator/`, `projects/`, `catalogue/`, `about/`, `admin/`)
- `api/admin.php` (handles direct image uploads, product add/edit/hide/delete, and site settings)
- `data/products.json` & `data/site-config.json`
- `uploads/` (writable folder for new product images)
- `.htaccess` (disables caching on `.json` files and blocks script execution in `uploads/`)

## 3. Upload to Hostinger
1. Open **Hostinger hPanel -> Files -> File Manager -> `public_html`**.
2. Compress the **contents inside** `out/` into a `.zip` file.
3. Upload the `.zip` into `public_html` and click **Extract** (make sure `index.html` and `api/` sit directly inside `public_html/`).
4. Ensure `public_html/data/` and `public_html/uploads/` have write permissions (`755`).

## 4. Managing Products Live
Open `https://yourdomain.com/admin/` from any phone or computer, enter your password, and you can:
- Upload panel textures & room photos directly (automatically compressed to WebP)
- Add new PVC panels
- Edit, hide, or delete old/unnecessary panels (unused uploaded images are cleaned up automatically)
- Update your WhatsApp number, phone, and showroom address
