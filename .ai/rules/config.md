---
paths:
  - config/filesystems.php
---

# Config

## Comprobantes: disco privado local o S3-compatible
El disco `receipts` es local en desarrollo y S3-compatible en producción (`RECEIPTS_DISK_DRIVER=s3` + `AWS_*`). En Laravel Cloud, el bucket con disk name `receipts` sobrescribe el disco. Nunca agregar `url`/`serve` ni publicar `Storage::url()`; el bucket debe ser privado.
