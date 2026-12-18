<?php

namespace SomeOrg\Module1;

/**
 * @deprecated 1.2.0 Use SomeOrg\Module1\KEPT_CONST instead
 */
const REMOVED_CONST = 1;

const REMOVED_UNDEPRECATED_CONST = 2;

const KEPT_CONST = 3;

/**
 * @deprecated 1.2.0 Use KEPT_CONST instead
 */
define('REMOVED_DEFINE', 4);

define('REMOVED_UNDEPRECATED_DEFINE', 5);

define('KEPT_DEFINE', 6);
