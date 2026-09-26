<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Categories and brands: simple per-shop name lists. */
class TaxonomyController extends Controller
{
    private const MODELS = ['categories' => Category::class, 'brands' => Brand::class];

    public function index(string $type)
    {
        $model = $this->model($type);

        return $model::orderBy('name')->withCount('products')->get();
    }

    public function store(Request $request, string $type)
    {
        $model = $this->model($type);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', $this->uniqueRule($type)],
        ]);

        return response()->json($model::create(['name' => trim($data['name'])]), 201);
    }

    public function update(Request $request, string $type, int $id)
    {
        $item = $this->find($type, $id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', $this->uniqueRule($type)->ignore($item->id)],
        ]);
        $item->update(['name' => trim($data['name'])]);

        return $item;
    }

    public function destroy(string $type, int $id)
    {
        $this->find($type, $id)->delete();

        return response()->noContent();
    }

    private function model(string $type): string
    {
        abort_unless(isset(self::MODELS[$type]), 404);

        return self::MODELS[$type];
    }

    private function find(string $type, int $id): Model
    {
        return $this->model($type)::findOrFail($id);
    }

    private function uniqueRule(string $type)
    {
        return Rule::unique($type, 'name')->where('shop_id', app(Tenant::class)->id());
    }
}
