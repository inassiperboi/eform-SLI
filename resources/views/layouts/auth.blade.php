<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Login' }} - SLI Document Management System</title>
    @include('partials.favicon')

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Styles -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-[#fbf9f5] text-slate-800 antialiased min-h-screen flex flex-col justify-between">
    <div class="flex-grow flex items-center justify-center p-4 sm:p-6 md:p-8">
        @yield('content')
    </div>

    <footer class="py-4 text-center text-xs text-slate-500 font-medium">
        Dibuat oleh IT Support PT. Sarana Logistik Indonesia 2026
    </footer>

    @livewireScripts
</body>
</html>
