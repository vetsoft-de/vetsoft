<?php
namespace Vetsoft\Tse;

/** USt-Saetze im Fiskaly-Belegschema (standard_v1). NULL = nicht steuerbar. */
enum VatRate: string
{
    case NORMAL = 'NORMAL';        // 19 %
    case REDUCED_1 = 'REDUCED_1';  // 7 %
    case NULL = 'NULL';            // 0 % / nicht steuerbar (Kassenbewegungen)
}
