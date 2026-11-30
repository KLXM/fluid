<?php

namespace Klxm\Fluid\RecordUrl\Schema;

use Klxm\Fluid\RecordUrl\AsFluidUrlSchema;
use Klxm\Fluid\RecordUrl\RecordUrl;
use Klxm\Fluid\RecordUrl\RecordUrlPattern;
use Klxm\Fluid\RecordUrl\RecordUrlSchema;
use Override;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Translation\Translatable;

/** @internal */
#[AsFluidUrlSchema('fluid.pattern', new Translatable('fluid_url_schema_pattern'), priority: 10)]
final class PatternSchema implements RecordUrlSchema
{
    #[Text(new Translatable('fluid_url_schema_pattern_label'), note: new Translatable('fluid_url_schema_pattern_note'), required: true, maxLength: 250)]
    public string $pattern = '{page}/trigger/{slug}';

    #[Text(new Translatable('fluid_url_schema_pattern_param'), note: new Translatable('fluid_url_schema_pattern_param_note'), required: true, maxLength: 60)]
    public string $param = '';

    #[Override]
    public function recordUrl(): RecordUrl
    {
        return new RecordUrlPattern($this->pattern, $this->param);
    }
}
