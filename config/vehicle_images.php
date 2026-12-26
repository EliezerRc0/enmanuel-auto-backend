<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Vehicle Image Storage
    |--------------------------------------------------------------------------
    |
    | Vehicle photographs are stored through Laravel Storage so that the same
    | code works with the local public disk and with an S3 compatible bucket.
    | The disk must be readable by the public catalog: either configure the
    | bucket for public read access or point "AWS_URL" to a CDN that serves it.
    |
    */

    'disk' => env('VEHICLE_IMAGES_DISK', 'public'),

    'directory' => env('VEHICLE_IMAGES_DIRECTORY', 'vehicles'),

    'max_size_kilobytes' => (int) env('VEHICLE_IMAGES_MAX_KILOBYTES', 8192),

    /*
    | Mime types accepted after the content of the file has been inspected.
    | The extension of the stored file is derived from this list, never from
    | the name supplied by the client.
    */
    'mimes' => ['image/jpeg', 'image/png', 'image/webp'],

];
