# Portal client

Portal web perquè els clients d'una oficina tècnica segueixin en un sol lloc els temes oberts amb l'equip tècnic, els recursos que tenen compartits i les hores de servei consumides.

*A small client portal for a technical office: shared open topics with
traffic-light priority, resource links and a monthly hours budget.
Vanilla JS + PHP 8 + MariaDB. UI in Catalan.*

![Captura del portal amb dades de demostració](docs/captura-portal.png)

## Què fa

- **Temes (acta viva)**: llista de temes oberts compartida entre el client i
  l'equip. Cada tema té prioritat amb semàfor (prioritari / mig / no
  prioritari), descripció, cos amb format bàsic, responsable de l'equip i
  estat acabat/obert. Filtres per prioritat i per responsable, reordenació
  arrossegant (també en grup) i desat automàtic.
- **Recursos i enllaços**: botons a les eines del client (visor de mapes,
  documents compartits, sensors…). Només l'equip els pot editar.
- **Bossa d'hores**: hores contractades al mes, hores fetes, saldo acumulat
  i desglossament mes a mes amb el detall de cada imputació. L'equip pot
  imprimir un informe mensual.
- **Dos accessos**: cada client entra només al seu portal; l'equip entra per
  `admin.html` i pot obrir i editar el portal de qualsevol client.
- Mode clar i fosc, i adaptat a mòbil.

## Requisits

- PHP 8.1 o superior amb `pdo_mysql`, `dom` i `mbstring`
- MariaDB 10.5+ o MySQL 8+
- Apache amb `.htaccess` actiu (o regles equivalents en nginx)

Sense dependències externes ni passos de compilació: funciona en un
allotjament compartit (cPanel).

## Instal·lació

1. Copia els fitxers al servidor (per exemple a `/portal/`).
2. Crea una base de dades i executa `sql/schema.sql`.
3. Per provar-lo, executa també `sql/demo.sql` (dades fictícies):
   - equip (`admin.html`): `anna` / `demo-equip`
   - client (`portal.html`): `vilademo` / `demo-client`
4. Copia `config/config.example.php` com a `config/config.php` i posa-hi les
   dades de connexió.
5. Obre `portal.html` (clients) o `admin.html` (equip).

En una instal·lació real, no carreguis `demo.sql` (o esborra'n les dades) i
fes servir HTTPS.

### Crear usuaris i clients

No hi ha pantalla d'alta: es fa des de la base de dades. Per generar el hash
d'una contrasenya:

```bash
php -r 'echo password_hash("la-contrasenya", PASSWORD_BCRYPT, ["cost" => 12]), "\n";'
```

```sql
-- Membre de l'equip (rol 'admin' o 'tecnic')
INSERT INTO usuaris (id, nom, password_hash, rol, color)
VALUES ('marta', 'Marta', '<hash>', 'admin', '#22c55e');

-- Client
INSERT INTO clients (id, nom, municipi, password_hash)
VALUES ('ajuntament-x', 'Ajuntament de X', 'X', '<hash>');
```

### Personalitzar

Al principi del `<script>` de `portal.html` hi ha l'objecte `PORTAL_CFG`:
lletra de la icona, subtítol, text del peu i un bloc opcional de logos de
suport institucional.

## Estructura

```
portal.html        Portal (client i equip)
admin.html         Entrada de l'equip i llista de clients
api/index.php      Router de l'API (api/index.php?r=<ruta>)
api/portal.php     Temes, enllaços, bossa d'hores
api/admin.php      Login de l'equip i llista de clients
api/session.php    Sessions PHP guardades a la base de dades
api/login_limit.php  Límit d'intents fallits de login
api/db.php         Connexió PDO
config/            Configuració (config.php no es puja al repositori)
sql/               Esquema i dades de demostració
docs/              Captura i logos institucionals
```

## Seguretat

- Contrasenyes amb bcrypt; sessió amb cookie `HttpOnly`, `Secure` (amb
  HTTPS) i `SameSite=Strict`.
- Límit d'intents fallits de login per usuari i per IP.
- El contingut amb format dels temes se sanitza al servidor (llista blanca
  d'etiquetes; només es conserva el color del text).
- Totes les consultes fan servir sentències preparades.

## Origen i finançament

El portal és un mòdul de l'aplicació de gestió interna d'**Officinalis
Pirenaica Enginyeria Ambiental SCCL**, una cooperativa d'enginyeria del
Pallars Sobirà. Aquest repositori en publica la part del portal de clients,
separada de la resta de l'aplicació.

El desenvolupament s'ha fet dins d'un projecte singular d'economia social i
solidària (exercici 2025).

Promou i finança: Generalitat de Catalunya.

![Generalitat de Catalunya, Departament d'Empresa i Treball · Economia social · Ministerio de Trabajo y Economía Social, SEPE](docs/logos/suport.png)

## Manteniment

Es publica tal com és, com a entregable del projecte. No es manté
activament ni s'hi accepten contribucions, però el pots fer servir i
adaptar lliurement d'acord amb la llicència.

## Llicència

[MIT](LICENSE). Els logos institucionals de `docs/logos/` són propietat dels
seus titulars i no estan coberts per aquesta llicència.
