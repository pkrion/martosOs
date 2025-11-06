# QConciertos Agenda Inteligente

Plugin de WordPress que automatiza la captura de conciertos y publicaciones editoriales para QConciertos usando Gemini, ofrece un panel de control completo, integra un mapa Leaflet enriquecido y gestiona la venta de banners vía WooCommerce.

## Funcionalidades principales

- Tipos de contenido personalizados para Salas y Conciertos con taxonomías de ciudades y géneros musicales, metadatos avanzados (estado, fuente, dirección, precios, banner, afiliados y coordenadas).
- Panel “QConciertos AI” con dashboard, registros de IA, sincronización manual por sala y configuración centralizada.
- Importación diaria opcional de Salas desde Google Sheets (API o CSV público) con detección de duplicados y seguimiento de sincronización.
- Automatización programable con Gemini (frecuencia, ventana de búsqueda, límite de eventos por sala) y generación diaria de artículos optimizados para SEO.
- Páginas públicas para salas con listado automático de próximos conciertos, enlaces Uber y marcado Schema de tipo `MusicVenue` y `MusicEvent` para SEO.
- Shortcode `[qconciertos_mapa]` con Leaflet para mostrar conciertos filtrables por ciudad, fechas, género, estado y disponibilidad de banner, incluyendo popups con acciones de monetización (Uber, Booking, afiliados y banners).
- Integración con WooCommerce para vender banners promocionales vinculados a cada concierto y seguimiento del estado del banner.
- Gestión de enlaces de afiliados y enlaces automáticos de Uber y Booking generados a partir de las coordenadas de la sala y la fecha del concierto.
- Compatibilidad SEO con Rank Math añadiendo títulos, descripciones y palabras clave dinámicas en conciertos y artículos generados, además de categorías y etiquetas específicas para las publicaciones diarias.

## Configuración

1. Activa el plugin desde el administrador de WordPress.
2. Ve a **QConciertos AI → IA & Automatización** e introduce la API Key de Gemini, frecuencia de sincronización y parámetros editoriales.
3. Configura en **QConciertos AI → Ajustes** el centro del mapa, proveedor de tiles, opciones de WooCommerce, moneda por defecto, plantillas Rank Math y referidos (Uber y Booking).
4. Completa la pestaña **IA & Automatización** con los parámetros de Google Sheets (ID, rango o URL CSV) si quieres importar Salas automáticamente.
5. Crea o importa Salas con su información de contacto, redes sociales y coordenadas, asignando su ciudad.
6. Lanza la sincronización manual desde el panel o desde cada sala para poblar conciertos iniciales y revisar los logs.
7. Inserta el shortcode en una página o entrada para mostrar el mapa interactivo.

## Requisitos

- WordPress 6.0 o superior.
- WooCommerce (opcional pero necesario para la venta de banners).
- Rank Math (opcional para mejoras SEO).
- Cuenta en Google AI Studio con acceso a Gemini y clave API válida.

## Desarrollo

El código está modularizado en la carpeta `includes/`. Ejecuta `npm` o `yarn` si deseas adaptar los assets; por defecto se sirven estáticos.
