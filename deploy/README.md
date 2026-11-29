# Llevar la web a un servidor sin Docker

Para un servidor con **Apache, PHP y MySQL instalados directamente** y acceso por SSH. Se copia lo que hay
en tu ordenador (base de datos, plugins con licencia, Bricks, fotos subidas) y el código propio sale de git.

Requisitos del servidor: PHP 8.2 o superior con las extensiones habituales de WordPress (`mysqli`, `curl`,
`mbstring`, `xml`, `gd` o `imagick`, `zip`, `intl`), Apache con `mod_rewrite`, `git` y
[WP-CLI](https://wp-cli.org/#installing).

Ninguna contraseña ni clave va al repo ni a un chat: se escriben en `deploy/server.env`, en el servidor.

## 1. En tu ordenador: exportar

Con el stack local arrancado, desde la raíz del repo:

```bash
bash deploy/export-local.sh
scp deploy/out/* USUARIO@SERVIDOR:~/skye-import/      # crea antes la carpeta: ssh USUARIO@SERVIDOR mkdir -p skye-import
```

Genera `skye.sql.gz` (base de datos), `wp-content.tar.gz` (todo `wp-content` menos `skye-core` y
`skye-child`) y `old-url.txt` (la dirección local, para sustituirla).

## 2. En el servidor: preparar

Base de datos vacía y su usuario (con una contraseña nueva, no la de tu ordenador):

```sql
CREATE DATABASE skye_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'skye_dev'@'localhost' IDENTIFIED BY 'PON-AQUI-UNA-CONTRASEÑA';
GRANT ALL PRIVILEGES ON skye_dev.* TO 'skye_dev'@'localhost';
```

El código y su configuración:

```bash
git clone https://github.com/cherplexed/skye-web.git ~/skye-web     # repo privado: con una deploy key o un token de solo lectura
cd ~/skye-web
cp deploy/server.env.example deploy/server.env
chmod 600 deploy/server.env
nano deploy/server.env        # dirección, carpeta, base de datos y claves (Revolut: las de sandbox)
```

## 3. En el servidor: instalar

```bash
bash deploy/server-setup.sh
```

Descarga WordPress en `DOCROOT`, escribe `wp-config.php`, descomprime `wp-content`, copia `skye-core` y
`skye-child`, importa la base de datos y cambia la dirección antigua por la nueva en todas las tablas
(también dentro de las plantillas de Bricks). Si se corta, se puede volver a lanzar.

## 4. En el servidor: Apache y HTTPS (una vez, con sudo)

El subdominio tiene que apuntar ya a la IP del servidor. Un sitio mínimo, por ejemplo en
`/etc/apache2/sites-available/skye-dev.conf`:

```apache
<VirtualHost *:80>
    ServerName skye-dev.example.com
    DocumentRoot /var/www/skye-dev
    <Directory /var/www/skye-dev>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
sudo a2enmod rewrite headers
sudo a2ensite skye-dev && sudo systemctl reload apache2
sudo certbot --apache -d skye-dev.example.com        # certificado y redirección a https
sudo chown -R USUARIO:www-data /var/www/skye-dev
sudo chmod -R g+w /var/www/skye-dev/wp-content/uploads
```

(Los nombres cambian en CentOS/Alma: `httpd`, `/etc/httpd/conf.d/`, usuario `apache`.)

### Con Cloudflare

El subdominio se crea en Cloudflare (DNS → añadir registro `A`, nombre del subdominio, IP del servidor).
Créalo primero en **Solo DNS** (nube gris), pide el certificado con `certbot` y comprueba que la web
carga por https. Si después activas el proxy (nube naranja), pon en SSL/TLS el modo **Completo (estricto)**:
con *Flexible*, Cloudflare habla con el servidor por http y WordPress entra en un bucle de redirecciones.

### Otras webs en el mismo servidor

Los scripts solo escriben en tres sitios: la carpeta `DOCROOT`, la base de datos `DB_NAME` y el clon del
repo. `server-setup.sh` se detiene si la carpeta no está vacía o la base de datos ya tiene tablas que no
puso él. Lo que sí es compartido y hay que mirar a mano:

- **PHP:** si el servidor tiene una versión anterior a la 8.2, no la actualices para todos: instala la 8.2
  o superior junto a la que hay y asígnala solo a este sitio (PHP-FPM por sitio).
- **Apache:** el sitio nuevo va en su propio archivo con su `ServerName`; usa `reload`, no `restart`.
  `a2enmod rewrite headers` no cambia nada si ya estaban activos.
- **certbot:** con `-d` y un solo dominio toca únicamente ese sitio.
- **MySQL:** el usuario nuevo solo tiene permisos sobre su base de datos.

## 5. Comprobar

- La portada, una ficha en cada idioma, la página de un tour con su calendario y el asistente.
- `wp --path=/var/www/skye-dev skye bot doctor`
- Que los buscadores quedan fuera: `curl -s https://skye-dev.example.com/ | grep -i robots` debe mostrar `noindex`.
- Bricks y WPML: registrar la licencia para la nueva dirección si la piden.
- Revolut: el dominio nuevo no está dado de alta, así que Apple Pay no aparecerá; tarjeta y Google Pay de sandbox sí.

## Actualizar después

Cada vez que se fusione algo en `main`:

```bash
cd ~/skye-web && bash deploy/update.sh            # solo código y plantillas
cd ~/skye-web && bash deploy/update.sh --seed     # además recarga el contenido piloto en los tres idiomas
```

O desde GitHub, sin entrar al servidor: Actions → *Deploy to test* → *Run workflow*. Necesita los secretos
`TEST_SSH_HOST`, `TEST_SSH_USER`, `TEST_SSH_KEY` (y `TEST_SSH_PORT` si no es el 22) y que el repo esté en
`/srv/skye-web` o que el usuario defina `TEST_PATH` en su `~/.bashrc`. Al encontrar `deploy/server.env`,
el despliegue ejecuta `deploy/update.sh` en vez de Docker.

`--seed` vuelve a escribir las fichas piloto: lo que alguien haya editado a mano en el administrador del
servidor en esas fichas se pierde.

## Volver a copiar todo desde tu ordenador

Repite los pasos 1 y 3. La base de datos del servidor se sustituye entera por la de tu ordenador.
