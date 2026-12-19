<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

enum FieldType: string
{
    case Bool = 'bool';
    case Int = 'int';
    case Float = 'float';
    case Text = 'text';
    case Password = 'password';
    case Select = 'select';
    case Json = 'json';
}
