<?php

namespace App\Modules\Chat\UI\Widgets;

class CardWidget extends BaseWidget
{
    public function type(): string
    {
        return 'card';
    }

    public function requiredProps(): array
    {
        return ['title'];
    }
}
