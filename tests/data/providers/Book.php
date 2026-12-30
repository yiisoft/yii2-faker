<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\faker\data\providers;

use Faker\Provider\Base;

class Book extends Base
{
    public function title(int $nbWords = 5): string
    {
        $sentence = $this->generator->sentence($nbWords);
        return mb_substr($sentence, 0, -1);
    }
}
