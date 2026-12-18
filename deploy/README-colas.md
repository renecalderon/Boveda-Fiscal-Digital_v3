# Colas y workers

El proyecto separa los jobs en dos colas para que un scraping lento del SAT no
retrase las determinaciones de los usuarios.

| Cola      | Jobs                                                    | Servicio systemd        |
|-----------|---------------------------------------------------------|-------------------------|
| `default` | `GenerarDeterminacionJob`, `GenerarDeterminacionDetalleJob`, resto | `boveda-worker.service` |
| `sat`     | `ActualizarEstadoSatJob`, `NormalizarVigentesJob`       | `boveda-worker-sat.service` |

La cola de cada job del SAT se define en `config/sat.php` (`'queue'`, override con
`SAT_QUEUE`). Ambos jobs la fijan en su constructor con `onQueue()`.

## Instalar en producción (una sola vez)

```bash
# 1. Desplegar el código (los jobs ya apuntan a la cola `sat`).
cd /var/www/boveda2.alden.mx
git pull
php artisan config:clear     # si cacheas config, luego config:cache

# 2. Restringir el worker actual SOLO a la cola default.
#    Edita /etc/systemd/system/boveda-worker.service y agrega --queue=default:
#    ExecStart=/usr/bin/php .../artisan queue:work --queue=default --memory=2048 ...
#    Agrega tambien (en [Service]) un apagado rapido para que los restarts no
#    queden bloqueados esperando un job lento del SAT (se acepta perderlo):
#    TimeoutStopSec=20

# 3. Instalar el nuevo servicio del SAT (ajusta antes User/Group si difiere).
sudo cp deploy/boveda-worker-sat.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now boveda-worker-sat

# 4. Reiniciar el worker default con su nuevo --queue y recargar codigo.
sudo systemctl restart boveda-worker

# 5. Verificar que ambos esten arriba.
sudo systemctl status boveda-worker boveda-worker-sat --no-pager
```

## Verificar

```bash
# Workers en linea
sudo systemctl status boveda-worker boveda-worker-sat --no-pager

# Pendientes por cola
php artisan tinker --execute="
DB::table('jobs')->get()->groupBy('queue')->map->count()->each(fn(\$c,\$q)=>print((\$q?:'default').': '.\$c.PHP_EOL));
"
```

## Nota importante

Sin el servicio `boveda-worker-sat` corriendo, los `ActualizarEstadoSatJob` y
`NormalizarVigentesJob` se encolan en `sat` y **nadie los procesa**. El worker
`default` ya no los toma. Los dos servicios deben estar activos.
