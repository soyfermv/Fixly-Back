<?php

namespace App\Services;

use Cloudinary\Cloudinary;

class CloudinaryService
{
    protected Cloudinary $cloudinary;

    public function __construct()
    {
        $this->cloudinary = new Cloudinary([
            'cloud' => [
                'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
                'api_key'    => env('CLOUDINARY_API_KEY'),
                'api_secret' => env('CLOUDINARY_API_SECRET'),
            ]
        ]);
    }

    public function subir($archivo, string $carpeta): string
    {
        $resultado = $this->cloudinary->uploadApi()->upload(
            $archivo->getRealPath(),
            ['folder' => "fixly/$carpeta"]
        );
        return $resultado['secure_url'];
    }

    public function eliminar(string $url): void
    {
        // Extrae el public_id de la URL
        preg_match('/fixly\/[^.]+/', $url, $matches);
        if (!empty($matches[0])) {
            $this->cloudinary->uploadApi()->destroy($matches[0]);
        }
    }
}