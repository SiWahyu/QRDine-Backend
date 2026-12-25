<?php

namespace App\Services\Admin;

use App\DTOs\MenuData;
use App\Models\Menu;
use App\Services\PlanLimitService;
use App\Services\SlugService;
use App\Support\CurrentRestaurant;
use Illuminate\Support\Facades\Storage;

class MenuService
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly SlugService $slugService,
        private readonly PlanLimitService $planLimitService,
    ) {}

    public function getAll()
    {
        return Menu::query()
            ->with(['category'])
            ->latest()
            ->get();
    }

    public function store(MenuData $data): Menu
    {
        $this->planLimitService->ensureCanCreate(app(CurrentRestaurant::class)->id(), 'menus');

        $imagePath = $data->image->store('menus', 'public');

        return Menu::create([
            'category_id' => $data->categoryId,
            'name' => $data->name,
            'slug' => $this->slugService->generate($data->name),
            'description' => $data->description,
            'price' => $data->price,
            'image' => $imagePath,
            'is_available' => $data->isAvailable,
        ]);
    }

    public function update(
        Menu $menu,
        MenuData $data,
    ): bool {

        $menuData = [
            'category_id' => $data->categoryId,
            'name' => $data->name,
            'slug' => $this->slugService->generate($data->name),
            'description' => $data->description,
            'price' => $data->price,
            'is_available' => $data->isAvailable,
        ];

        if ($data->image) {

            $imagePath = $data->image->store('menus', 'public');
            $menuData['image'] = $imagePath;

            if ($menu->image) {
                Storage::disk('public')->delete($menu->image);
            }
        }

        return $menu->update($menuData);
    }

    public function updateAvailability(Menu $menu, bool $isAvailable): Menu
    {
        $menu->update([
            'is_available' => $isAvailable,
        ]);

        return $menu->fresh();
    }
}
