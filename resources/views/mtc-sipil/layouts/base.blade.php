<?php

$menus = [
    [
        'label' => 'MTC Sipil',
        'menu' => [
            [
                'path' => 'mtc-sipil/form',
                'label' => 'Form Inspeksi Sipil',
                'icon' => 'mdi-file-document-edit-outline',
                'permission' => 'mtc_sipil_form',
                'submenu' => [],
            ],
            [
                'path' => 'mtc-sipil/data',
                'label' => 'Data Inspeksi Sipil',
                'icon' => 'mdi-table-large',
                'permission' => 'mtc_sipil_data',
                'submenu' => [],
            ],
            [
                'path' => 'mtc-sipil/approval',
                'label' => 'Approval Sipil',
                'icon' => 'mdi-check-decagram-outline',
                'permission' => 'mtc_sipil_approval',
                'submenu' => [],
            ],
            [
                'path' => 'mtc-sipil/agenda',
                'label' => 'Agenda Sipil',
                'icon' => 'mdi-calendar-clock-outline',
                'permission' => 'mtc_sipil_agenda',
                'submenu' => [],
            ],
        ],
    ],
];

?>

<x-templates.velzon-hs.base nameIcon="office-building-cog-outline" menus="{!! json_encode($menus) !!}">

    <x-slot name="title">
        @yield('title', 'MTC Sipil')
    </x-slot>

    <x-slot name="longName">MTC Sipil</x-slot>
    <x-slot name="shortName">MTC</x-slot>

    @yield('content')

    <x-slot name="styles">
        <link rel="stylesheet" href="{{ asset('assets/css/select2.min.css') }}">
        @stack('styles')
    </x-slot>

    <x-slot name="scripts">
        <script src="{{ asset('assets/plugins/global/select2.full.min.js') }}"></script>
        @stack('scripts')
    </x-slot>
</x-templates.velzon-hs.base>
