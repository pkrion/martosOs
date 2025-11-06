# QConciertos Agenda Inteligente

Plugin de WordPress que automatiza la captura de conciertos y publicaciones editoriales para QConciertos usando Gemini, integra un mapa Leaflet y gestiona la venta de banners vía WooCommerce.

## Funcionalidades principales

- Tipos de contenido personalizados para Salas y Conciertos con taxonomía de ciudades.
- Sincronización semanal automatizada mediante WP-Cron y Gemini para crear nuevos conciertos sin duplicados.
- Generación diaria de dos artículos editoriales basados en los conciertos más recientes.
- Shortcode `[qconciertos_mapa]` con Leaflet para mostrar conciertos filtrables en el front-end.
- Integración con WooCommerce para vender banners promocionales vinculados a cada concierto.
- Gestión de enlaces de afiliados y Uber para monetización directa.
- Compatibilidad SEO con Rank Math añadiendo descripciones dinámicas.

## Configuración

1. Activa el plugin desde el administrador de WordPress.
2. Ve a **QConciertos IA → Ajustes** e introduce la API Key de Gemini junto con tus enlaces de referido.
3. Crea o importa Salas con su información de contacto y coordenadas.
4. Lanza la sincronización manual para poblar conciertos iniciales.
5. Inserta el shortcode en una página o entrada para mostrar el mapa.

## Requisitos

- WordPress 6.0 o superior.
- WooCommerce (opcional pero necesario para la venta de banners).
- Rank Math (opcional para mejoras SEO).
- Cuenta en Google AI Studio con acceso a Gemini y clave API válida.

## Desarrollo

El código está modularizado en la carpeta `includes/`. Ejecuta `npm` o `yarn` si deseas adaptar los assets; por defecto se sirven estáticos.
