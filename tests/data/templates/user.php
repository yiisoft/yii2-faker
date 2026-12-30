<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

/** @var \Faker\Generator $faker */

use yii\base\Security;

return [
    'username' => $faker->userName(),
    'email' => $faker->email(),
    'auth_key' => (new Security())->generateRandomString(),
    'created_at' => time(),
    'updated_at' => time(),
];
