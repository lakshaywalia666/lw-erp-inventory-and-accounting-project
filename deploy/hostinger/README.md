# Hostinger split public/private layout

Use this split layout when hPanel serves the domain from `public_html`.

```text
/home/ACCOUNT/domains/YOUR-DOMAIN/
├── private/
│   └── business-erp/       Laravel app, vendor, .env, storage, backups
└── public_html/            only index.php, .htaccess, build, icons and public files
```

1. Upload the application release to `/home/ACCOUNT/domains/YOUR-DOMAIN/private/business-erp`.
2. Upload the contents of the release `public_html` folder to the domain's `public_html`.
3. Keep the two folders side by side as shown. If the private app must live elsewhere, set `ERP_PRIVATE_PATH` in the web server environment.
4. Copy `.env.hostinger.example` to private `.env`, enter the hPanel database credentials, and set `PUBLIC_PATH` to the absolute `public_html` path.
5. Run Composer, migrations, owner creation, storage link and optimization from the private application directory.

The release builder deliberately excludes local SQLite files, logs, sessions, cached views, uploads and backups. It creates empty runtime directories; make `storage` and `bootstrap/cache` writable by the PHP user after upload.

Never place `.env`, `vendor`, `app`, `config`, `database`, `storage`, backups, logs, documents or the full project inside `public_html`.
