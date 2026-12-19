<?php
namespace App\Enums;
enum CommercialRuleMode: string { case PrecioFijoReserva='fixed_booking'; case PrecioParticipante='per_participant'; case DescuentoPorcentual='percentage_discount'; case DescuentoFijoReserva='fixed_discount_booking'; case DescuentoFijoParticipante='fixed_discount_participant'; }
