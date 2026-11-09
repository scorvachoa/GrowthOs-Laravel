# Avatares SVG del perfil

Deja aquí los `.svg` que quieras usar como avatar. El catálogo se arma solo a
partir de los nombres de archivo y **no se agrupa por género**: todos aparecen
en una única rejilla en el selector.

## Nombres de archivo

El sufijo `-svgrepo-com` se elimina y el resto se normaliza a slug; de ahí
salen la clave que se guarda en `users.settings.avatar` y la etiqueta visible:

| Archivo | Clave guardada | Etiqueta |
| --- | --- | --- |
| `actor-chaplin-comedy-svgrepo-com.svg` | `actor-chaplin-comedy` | Actor Chaplin Comedy |
| `lion-svgrepo-com.svg` | `lion` | Lion |

- Si el archivo no trae el sufijo, se usa el nombre completo.
- Acentos, espacios y símbolos se convierten en `-` y todo pasa a minúsculas.
- Puedes agregar tantos archivos como quieras; aparecen al compilar.
- Si la carpeta queda vacía, el selector usa los emojis de respaldo.

## Formato recomendado

- Lienzo cuadrado (`viewBox="0 0 128 128"`), fondo transparente.
- Pequeño margen interior: se recortan en cuadrado redondeado de 80 px
  (perfil) y 44 px (selector).
- Sin scripts, fuentes externas ni recursos remotos: se sirven como imagen.
