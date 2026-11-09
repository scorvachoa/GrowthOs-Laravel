# Avatares SVG del perfil

Deja aquí los archivos con el nombre exacto de cada clave del catálogo
(`resources/js/config/avatars.js`). Vite los detecta al compilar y los usa
automáticamente; si un archivo no existe, el avatar sigue mostrando su emoji.

| Archivo | Avatar | Grupo |
| --- | --- | --- |
| `lion.svg` | León | Masculino |
| `fox.svg` | Zorro | Masculino |
| `wolf.svg` | Lobo | Masculino |
| `tiger.svg` | Tigre | Masculino |
| `eagle.svg` | Águila | Masculino |
| `butterfly.svg` | Mariposa | Femenino |
| `rabbit.svg` | Coneja | Femenino |
| `cat.svg` | Gata | Femenino |
| `unicorn.svg` | Unicornio | Femenino |
| `swan.svg` | Cisne | Femenino |

Recomendaciones:

- Lienzo cuadrado (por ejemplo `viewBox="0 0 128 128"`), fondo transparente.
- Se muestran recortados en un cuadrado redondeado de 80 px (perfil) y 44 px
  (selector), así que conviene dejar un pequeño margen interior.
- El SVG no debe incluir scripts ni fuentes externas; se sirve como imagen.
