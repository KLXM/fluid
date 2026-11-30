<?php

namespace Klxm\Fluid\RecordUrl;

/**
 * Freely definable kind of address: public properties with the core's form fields (`#[Text]`, `#[Choice]` …) are its
 * settings in the backend; scalar values only. {@see recordUrl()} makes the profile from them.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
interface RecordUrlSchema
{
    public function recordUrl(): RecordUrl;
}
