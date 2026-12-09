<?php
declare(strict_types=1);
namespace mara\core\tools;
use mara\core\CadDrawing;
final class CreateCad implements ToolInterface {
    public function name(): string { return 'create_cad'; }
    public function status(): string { return LANG['STATUS_CREATECAD']; }
    public function definition(): array {
        $number=['type'=>'number'];
        $point=['type'=>'array','items'=>$number,'minItems'=>2,'maxItems'=>2];
        $properties=['id'=>['type'=>'string','description'=>'Unique ASCII identifier: letters, digits, underscore or hyphen.'],
            'type'=>['type'=>'string','enum'=>['line','polyline','rectangle','circle','arc','text']],
            'layer'=>['type'=>'string','description'=>'Name declared in drawing.layers, or 0.'],
            'start'=>$point,'end'=>$point,'points'=>['type'=>'array','items'=>$point,'minItems'=>2,'maxItems'=>500],
            'closed'=>['type'=>'boolean'],'text'=>['type'=>'string','maxLength'=>200]];
        foreach (['x','y','width','height','cx','cy','radius','start_angle','end_angle','rotation'] as $name) $properties[$name]=$number;
        return ['type'=>'function','function'=>['name'=>$this->name(),
            'description'=>'General JSON interface; prefer cad_program for its simpler CAD calls when available. Create a precise 2D CAD drawing in millimetres as editable DXF R12, SVG preview and JSON source. Use this instead of generate_image for technical drawings, plates, contours or measured plans. The UI automatically displays the preview and download links. Pass drawing as a JSON OBJECT, not as a quoted JSON string. Use double-quoted JSON keys and never include Markdown (** or backticks) in JSON syntax. Supply structured geometry, not Python, SVG or DXF code. Schema: line requires start/end [x,y]; polyline requires points and optional closed; rectangle requires x,y,width,height and optional rotation about x,y; circle requires cx,cy,radius; arc requires cx,cy,radius,start_angle,end_angle counterclockwise in degrees; text requires x,y,text,height and optional rotation. Size fields must be positive. radius is HALF the diameter! Only include fields relevant to each entity type. Use stable unique entity IDs. Declare layer names before using them, or use layer 0. All coordinates are absolute XY in mm; Z is zero. If critical dimensions are unspecified, ask the user instead of inventing them. Circles are hole outlines, not 3D Boolean holes. Annotation text is not associative dimensioning. Place dimension lines and labels outside the overall part contour whenever practical; keep them legible and avoid crossing geometry or other labels. Internal dimensions are acceptable when external placement would be unclear or impractical. Distinguish overall dimensions from individual trimmed segment lengths: after a fillet, a shortened top edge does not represent the full part width. For overall size use an unchanged full-width/full-height edge or dim() with the actual overall extremities. For an upper horizontal edge, use a positive dim_width offset to place its dimension above the part; the default negative offset places it below that edge and may be inside the part. This tool creates a new complete drawing/card; it does not mutate a previous card. To add annotations or change an earlier drawing, call this tool again with the full revised geometry, including unchanged entities. A short yes/okay accepting your offered CAD work means execute that work. Never claim an edit is complete without a successful tool call in the current response. Output has no constraint solving or manufacturing validation. After success explain what was created without fabricating links or embedding a duplicate preview. If validation fails, correct the geometry using the error and retry.',
            'parameters'=>['type'=>'object','properties'=>['drawing'=>['type'=>'object','properties'=>[
                'schema_version'=>['type'=>'integer','enum'=>[1]],'units'=>['type'=>'string','enum'=>['mm']],
                'title'=>['type'=>'string','maxLength'=>200],
                'layers'=>['type'=>'array','maxItems'=>64,'items'=>['type'=>'object','properties'=>['name'=>['type'=>'string'],'color'=>['type'=>'integer','minimum'=>1,'maximum'=>255]],'required'=>['name'],'additionalProperties'=>false]],
                'entities'=>['type'=>'array','minItems'=>1,'maxItems'=>500,'items'=>['type'=>'object','properties'=>$properties,'required'=>['id','type'],'additionalProperties'=>false]]
            ],'required'=>['entities'],'additionalProperties'=>false]],'required'=>['drawing'],'additionalProperties'=>false]]];
    }
    /** Some local tool-call serializers stringify nested objects; decode data, never execute it. */
    public static function drawingArgument(mixed $value): array {
        if (is_string($value)) {
            if (strlen($value)>262144) throw new \InvalidArgumentException('CAD drawing JSON exceeds 256 KiB');
            try { $value=json_decode($value,true,64,JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) {
                throw new \InvalidArgumentException('drawing contains invalid JSON ('.$e->getMessage().'). '
                    .'Correct the full drawing and call create_cad again. Pass drawing as a JSON object, not a quoted string. '
                    .'All keys must be double-quoted; remove Markdown such as ** and backticks. Do not change requested dimensions while correcting JSON.');
            }
        }
        if (!is_array($value) || array_is_list($value)) {
            throw new \InvalidArgumentException('create_cad expects {"drawing":{"entities":[...]}}. '
                .'drawing must be a nonempty JSON object, not a list, null or plain text. Correct the arguments and retry.');
        }
        return $value;
    }

    public function execute(array $args,array $context=[]): mixed {
        $drawing=self::drawingArgument($args['drawing'] ?? null);
        $result=CadDrawing::create($drawing);
        return $result+['message'=>'Drawing created. Preview and download links are already displayed. State millimetres and explain the geometry. Native CAD unit/compatibility testing is still required.'];
    }
}
return new CreateCad();
