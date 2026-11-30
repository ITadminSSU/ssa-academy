<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">

<head>
   {{-- Google tag (GTM-NQ5QSV57). Off on local machines so developer visits stay out of the live project. --}}
   @unless (app()->environment('local'))
      <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-NQ5QSV57"></script>
      <script>
         window.dataLayer = window.dataLayer || [];
         function gtag(){dataLayer.push(arguments);}
         gtag('js', new Date());
      </script>
   @endunless

   <meta charset="utf-8">
   <meta
      name="viewport"
      content="width=device-width, initial-scale=1"
   >
   <meta
      name="csrf-token"
      content="{{ csrf_token() }}"
   >

   {{-- Microsoft Clarity. Off on local machines so developer visits stay out of the live project. --}}
   @unless (app()->environment('local'))
      <script type="text/javascript">
         (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
         })(window, document, "clarity", "script", "z8f1spis5h");
      </script>
   @endunless

   {{-- Inline style to set the HTML background color based on our theme in app.css --}}
   <style>
      html {
         background-color: oklch(1 0 0);
      }

      html.dark {
         background-color: oklch(0.145 0 0);
      }

   </style>

   <script>
      (function () {
         // Light mode only. Dark mode is disabled to avoid unreadable text.
         document.documentElement.classList.remove('dark');
      })();
   </script>

   @php
      $seoDescription = \App\Support\SeoMeta::descriptionOverride(request());
   @endphp
   @if (app('system_settings'))
      <title inertia>
         {{ $metaTitle ?? app('system_settings')->fields['name'] }}
      </title>
      <meta
         name="description"
         content="{{ $seoDescription ?? $metaDescription ?? app('system_settings')->fields['description'] }}"
      >
      <meta
         name="keywords"
         content="{{ $metaKeywords ?? app('system_settings')->fields['keywords'] }}"
      >
      <meta
         name="author"
         content="{{ app('system_settings')->fields['author'] }}"
      >

      @php
         $faviconUrl = \App\Support\Branding::resolveFavicon(app('system_settings')?->fields['favicon'] ?? null);
      @endphp
      <link
         rel="icon"
         href="{{ $faviconUrl }}"
         sizes="any"
         type="image/png"
      >
      <link
         rel="shortcut icon"
         href="{{ $faviconUrl }}"
         type="image/png"
      >
      <link
         rel="icon"
         href="{{ \App\Support\Branding::versionPublicPath('/favicon-32x32.png') }}"
         sizes="32x32"
         type="image/png"
      >
      <link
         rel="icon"
         href="{{ \App\Support\Branding::versionPublicPath('/favicon-16x16.png') }}"
         sizes="16x16"
         type="image/png"
      >
      <link
         rel="apple-touch-icon"
         href="{{ \App\Support\Branding::versionPublicPath('/apple-touch-icon.png') }}"
      >

      <meta
         property="og:type"
         content="{{ $ogType ?? 'website' }}"
      >
      <meta
         property="og:url"
         content="{{ $ogUrl ?? env('APP_URL', config('app.url')) }}"
      >
      <meta
         property="og:title"
         content="{{ $ogTitle ?? (app('system_settings')->fields['title'] ?? app('system_settings')->fields['name']) }}"
      >
      <meta
         property="og:description"
         content="{{ $ogDescription ?? app('system_settings')->fields['description'] }}"
      >
      <meta
         property="og:site_name"
         content="{{ app('system_settings')->fields['name'] }}"
      >

      @if (!empty($ogImage))
         <meta
            property="og:image"
            content="{{ $ogImage }}"
         >
         <meta
            property="og:image:width"
            content="1200"
         >
         <meta
            property="og:image:height"
            content="630"
         >
         <meta
            property="og:image:alt"
            content="{{ $ogTitle ?? app('system_settings')->fields['name'] }}"
         >
      @elseif (!empty(app('system_settings')->fields['banner']))
         <meta
            property="og:image"
            content="{{ app('system_settings')->fields['banner'] }}"
         >
         <meta
            property="og:image:width"
            content="1000"
         >
         <meta
            property="og:image:height"
            content="600"
         >
         <meta
            property="og:image:alt"
            content="{{ app('system_settings')->fields['name'] }}"
         >
      @endif

      <meta
         name="twitter:card"
         content="{{ $twitterCard ?? 'summary_large_image' }}"
      >
      <meta
         name="twitter:title"
         content="{{ $twitterTitle ?? (app('system_settings')->fields['title'] ?? app('system_settings')->fields['name']) }}"
      >
      <meta
         name="twitter:description"
         content="{{ $twitterDescription ?? app('system_settings')->fields['description'] }}"
      >
      @if (!empty($twitterImage))
         <meta
            name="twitter:image"
            content="{{ $twitterImage }}"
         >
      @elseif (!empty(app('system_settings')->fields['banner']))
         <meta
            name="twitter:image"
            content="{{ app('system_settings')->fields['banner'] }}"
         >
      @endif
   @endif

   <link rel="canonical" href="{{ \App\Support\SeoMeta::canonicalUrl(request()) }}">
   <meta name="robots" content="{{ \App\Support\SeoMeta::robotsContent(request()) }}">

   <link
      rel="preconnect"
      href="https://fonts.bunny.net"
   >
   <link
      href="https://fonts.bunny.net/css?family=plus-jakarta-sans:500,600,700,800|source-sans-3:400,500,600,700|playfair-display:400,500,600,400i,500i,600i|barlow:400,500,600,700,800|bebas-neue:400|anton:400|manrope:400,500,600,700,800|dm-mono:400,500|caveat:500,600,700"
      rel="stylesheet"
   />

   @routes
   @viteReactRefresh
   @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
   @inertiaHead
</head>

<body class="font-sans antialiased">
   @inertia

   {{-- Inject Global Style AFTER app styles so it wins in the cascade --}}
   @php($globalStyle = app('system_settings')->fields['global_style'] ?? '')
   @if ($globalStyle)
      <style
         data-global-style
         type="text/css"
      >
         {!! $globalStyle !!}
      </style>
   @endif

</body>

</html>
