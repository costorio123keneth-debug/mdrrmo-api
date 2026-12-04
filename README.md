# Sogod MDRRMO API — Southern Leyte

Deploy using Docker on Render. Set DATABASE_URL to a dedicated Sogod PostgreSQL database with PostGIS enabled and the existing public.emergency_incidents schema. Set MDRRMO_ALLOWED_ORIGIN to the exact Sogod constituents website origin (no trailing slash). If unset, the previous website origin is retained for compatibility. Update the frontend API base URL if deploying a new Render service.

This package changes branding and aligns the incident detail endpoint and database helper. It does not migrate existing records, enforce municipal boundaries, or include GIS layers. Do not reuse San Francisco incident data as Sogod data. Existing public read endpoints have no authentication; configure access controls before production use. Optional photo validation does not persist photos.
