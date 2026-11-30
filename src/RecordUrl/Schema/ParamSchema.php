<?php

namespace Klxm\Fluid\RecordUrl\Schema;

use Klxm\Fluid\RecordUrl\AsFluidUrlSchema;
use Klxm\Fluid\RecordUrl\RecordUrl;
use Klxm\Fluid\RecordUrl\RecordUrlParam;
use Klxm\Fluid\RecordUrl\RecordUrlSchema;
use Override;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Translation\Translatable;

/** @internal */
#[AsFluidUrlSchema('fluid.param', new Translatable('fluid_url_schema_param'), priority: 20)]
final class ParamSchema implements RecordUrlSchema
{
    #[Text(new Translatable('fluid_url_schema_param_name'), note: new Translatable('fluid_url_schema_param_name_note'), required: true, maxLength: 60)]
    public string $param = '';

    #[Override]
    public function recordUrl(): RecordUrl
    {
        return new RecordUrlParam($this->param);
    }
}
