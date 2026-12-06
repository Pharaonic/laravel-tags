<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Tests\RefreshDatabaseTestCase;
use Pharaonic\Laravel\Tags\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');
uses(RefreshDatabaseTestCase::class)->in('RefreshDatabase');
