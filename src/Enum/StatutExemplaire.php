<?php

namespace App\Enum;

enum StatutExemplaire: string
{
    case DISPONIBLE = 'DISPONIBLE';
    case PRETE = 'PRETE';
    case A_RETIRER = 'A_RETIRER';
    case EN_TRANSIT = 'EN_TRANSIT';
    case PERDU = 'PERDU';
    case ABIME = 'ABIME';
}