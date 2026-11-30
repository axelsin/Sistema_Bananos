<?php

namespace App\Enums;

enum CanalNotificacion: string
{
    case Correo = 'correo';
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Sistema = 'sistema';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Correo => 'Correo',
            self::Sms => 'SMS',
            self::Whatsapp => 'WhatsApp',
            self::Sistema => 'Sistema',
        };
    }
}
