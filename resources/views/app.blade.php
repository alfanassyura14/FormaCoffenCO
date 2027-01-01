<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="theme-color" content="#FFFFFF" />
    <link rel="icon" href="/source/icon.png" />
    <title>FORMA COFFE & CO</title>
    <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset('resources/fonts/inter.woff2') }}" crossorigin />
    @viteReactRefresh
    @vite('resources/js/main.jsx')
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
