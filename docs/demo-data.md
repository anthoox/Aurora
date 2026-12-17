# Datos de demostración

`DemoSeeder` crea datos ficticios y reutilizables para revisar el panel: tres
usuarios, servicios y orígenes flamencos, clientes, interacciones, mensajes y
reservas pasadas, actuales y futuras. Está protegido contra ejecución en
producción y no forma parte de `DatabaseSeeder`.

En un entorno local con el esquema ya migrado:

```powershell
php artisan db:seed --class=Database\Seeders\DemoSeeder
```

Usuarios de demostración (contraseña `aurora-demo`):

- `admin-demo@aurora.test` — administrador.
- `gestor-demo@aurora.test` — gestor.
- `operador-demo@aurora.test` — operador.

El seeder económico se ejecuta por separado y exige que exista la tabla de
instantáneas económicas:

```powershell
php artisan db:seed --class=Database\Seeders\EconomicDemoSeeder
```

No ejecutarlo en producción ni antes de aplicar la migración económica. Ningún
seeder envía correos ni despacha trabajos de notificación.
