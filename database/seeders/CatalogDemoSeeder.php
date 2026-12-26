<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\ProductCashbackType;
use App\Enums\ProductVerificationStatus;
use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\UnitOfMeasure;
use App\Enums\VehicleType;
use App\Models\Agronomist;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductHighlight;
use App\Models\ProductNutritionFact;
use App\Models\ProductPackage;
use App\Models\ProductVerification;
use App\Models\Recipe;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class CatalogDemoSeeder extends Seeder
{
    /**
     * Documented dev-only login password for seeded agronomist & delivery partner accounts.
     * Refused in production (APP_ENV=production).
     */
    public const DEV_PASSWORD = 'DevPass@2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Refusing to run CatalogDemoSeeder when APP_ENV=production.');
        }

        // Ensure Spatie roles exist (safe & idempotent)
        $this->call(RoleSeeder::class);

        $actor = $this->resolveActor();

        DB::transaction(function () use ($actor): void {
            $serviceAreas = $this->ensureBengaluruServiceAreas();
            $stores = $this->ensureLocalStores($actor, $serviceAreas);
            $agronomists = $this->seedAgronomists($actor);
            $this->seedDeliveryPartners($actor, $serviceAreas);
            $categories = $this->seedCategories($actor);
            $this->seedProductsAndDependents($actor, $categories, $stores, $agronomists);
        }, 5);
    }

    private function resolveActor(): ?User
    {
        return User::query()
            ->whereHas('roles', static fn ($q) => $q->whereIn('name', [AdminRole::SuperAdmin->value, AdminRole::Admin->value]))
            ->orderBy('id')
            ->first()
            ?? User::query()->orderBy('id')->first();
    }

    /**
     * @return Collection<int, ServiceArea>
     */
    private function ensureBengaluruServiceAreas()
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['is_active' => true],
        );

        $entries = [
            ['area' => 'Indiranagar', 'pincode' => '560038', 'charge' => 2500, 'capacity' => 80],
            ['area' => 'Koramangala', 'pincode' => '560034', 'charge' => 2500, 'capacity' => 80],
            ['area' => 'Ulsoor', 'pincode' => '560008', 'charge' => 2500, 'capacity' => 60],
            ['area' => 'JP Nagar', 'pincode' => '560078', 'charge' => 3000, 'capacity' => 70],
            ['area' => 'New Thippasandra', 'pincode' => '560075', 'charge' => 2500, 'capacity' => 60],
        ];

        $result = collect();
        foreach ($entries as $entry) {
            $area = Area::query()->firstOrCreate(
                ['city_id' => $city->id, 'name' => $entry['area']],
                ['is_active' => true],
            );

            $sa = ServiceArea::query()->firstOrCreate(
                ['area_id' => $area->id, 'pincode' => $entry['pincode']],
                [
                    'delivery_charge_paise' => $entry['charge'],
                    'daily_capacity' => $entry['capacity'],
                    'is_active' => true,
                ],
            );

            $result->push($sa);
        }

        return $result;
    }

    /**
     * @param  Collection<int, ServiceArea>  $serviceAreas
     * @return Collection<int, LocalStore>
     */
    private function ensureLocalStores(?User $actor, $serviceAreas)
    {
        $activeStores = LocalStore::query()->where('is_active', true)->orderBy('id')->get();
        if ($activeStores->isNotEmpty()) {
            return $activeStores;
        }

        $primaryArea = $serviceAreas->first();
        $area = Area::query()->find($primaryArea->area_id);

        $store = LocalStore::query()->firstOrCreate(
            ['store_code' => 'NB-STR-001'],
            [
                'name' => 'Indiranagar Fresh Hub',
                'contact_person' => 'Store Manager',
                'mobile_number' => '+919000000201',
                'email' => 'indiranagar.hub@naatifresh.test',
                'address' => '100 Feet Road, Indiranagar, Bengaluru 560038',
                'city_id' => $area->city_id,
                'area_id' => $area->id,
                'is_active' => true,
                'auto_assign_enabled' => false,
                'partner_assignment_mode' => StorePartnerAssignmentMode::Manual,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ],
        );

        foreach ($serviceAreas as $sa) {
            $store->serviceAreas()->syncWithoutDetaching([$sa->id]);
        }

        return collect([$store]);
    }

    /**
     * Keep existing agronomists untouched; add demo agronomists by canonical mobile number
     * so there are at least 4 agronomists total.
     *
     * @return Collection<int, Agronomist>
     */
    private function seedAgronomists(?User $actor)
    {
        $defs = [
            [
                'code' => 'AGR-DEMO-01',
                'name' => 'Dr. Kavitha Rao',
                'mobile' => '+919000000001',
                'email' => 'kavitha.rao@naatifresh.test',
                'qualification' => 'Ph.D. Agronomy, UAS Bengaluru',
                'credentials' => '12 years experience · Region: Kolar & Chikkaballapur · Organic Residue-Free Specialist',
                'short_bio' => 'Leads soil health, post-harvest grading, and pesticide-free verification across Kolar and Chikkaballapur partner farms (12 years experience).',
            ],
            [
                'code' => 'AGR-DEMO-02',
                'name' => 'Dr. Manjunath Gowda',
                'mobile' => '+919000000002',
                'email' => 'manjunath.gowda@naatifresh.test',
                'qualification' => 'M.Sc. Horticulture, UHS Bagalkot',
                'credentials' => '9 years experience · Region: Mandya & Mysuru · Leafy Greens & Root Crops',
                'short_bio' => 'Specialises in moisture management and freshness audits for leafy greens, herbs, and native tubers from Mandya and Mysuru (9 years experience).',
            ],
            [
                'code' => 'AGR-DEMO-03',
                'name' => 'Dr. Rekha Kulkarni',
                'mobile' => '+919000000003',
                'email' => 'rekha.kulkarni@naatifresh.test',
                'qualification' => 'M.Sc. Plant Pathology, UAS Dharwad',
                'credentials' => '10 years experience · Region: Belagavi & Hassan · Orchard & Exotic Produce',
                'short_bio' => 'Inspects orchard maturity, brix levels, and cold-chain readiness for Karnataka fruits and exotic vegetables (10 years experience).',
            ],
            [
                'code' => 'AGR-DEMO-04',
                'name' => 'Dr. Siddharth Hegde',
                'mobile' => '+919000000004',
                'email' => 'siddharth.hegde@naatifresh.test',
                'qualification' => 'B.Sc. Agriculture & MBA Agribusiness, UAS Bengaluru',
                'credentials' => '7 years experience · Region: Ramanagara & Tumakuru · GAP Certification Lead',
                'short_bio' => 'Coordinates Good Agricultural Practices compliance and farm-to-hub traceability across Ramanagara and Tumakuru clusters (7 years experience).',
            ],
        ];

        $seeded = collect();
        foreach ($defs as $def) {
            $user = User::query()->updateOrCreate(
                ['mobile_number' => $def['mobile']],
                [
                    'name' => $def['name'],
                    'email' => $def['email'],
                    'password' => Hash::make(self::DEV_PASSWORD),
                    'account_status' => AccountStatus::Active,
                ],
            );

            if (! $user->hasRole(AgronomistRole::Agronomist->value)) {
                $user->assignRole(AgronomistRole::Agronomist->value);
            }

            $agronomist = Agronomist::query()->updateOrCreate(
                ['agronomist_code' => $def['code']],
                [
                    'user_id' => $user->id,
                    'name' => $def['name'],
                    'qualification' => $def['qualification'],
                    'short_bio' => $def['short_bio'],
                    'credentials' => $def['credentials'],
                    'photo_disk' => null,
                    'photo_path' => null,
                    'photo_original_name' => null,
                    'is_active' => true,
                    'portal_access_enabled' => true,
                    'account_invited_at' => now(),
                    'account_suspended_at' => null,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );

            $seeded->push($agronomist);
        }

        return $seeded;
    }

    /**
     * Keep existing delivery partners untouched; add 5 demo partners by canonical mobile
     * (4 Active, 1 Inactive) assigned to Bengaluru service areas including 560038 Indiranagar.
     *
     * @param  Collection<int, ServiceArea>  $serviceAreas
     */
    private function seedDeliveryPartners(?User $actor, $serviceAreas): void
    {
        $defs = [
            [
                'code' => 'DP-DEMO-01',
                'name' => 'Ramesh Naik',
                'mobile' => '+919000000101',
                'email' => 'ramesh.naik@naatifresh.test',
                'vehicle' => VehicleType::Motorcycle,
                'reg' => 'KA-03-NF-1001',
                'address' => '12th Main, Indiranagar, Bengaluru 560038',
                'availability' => PartnerAvailabilityStatus::Available,
                'is_active' => true,
            ],
            [
                'code' => 'DP-DEMO-02',
                'name' => 'Suresh Babu',
                'mobile' => '+919000000102',
                'email' => 'suresh.babu@naatifresh.test',
                'vehicle' => VehicleType::Scooter,
                'reg' => 'KA-03-NF-1002',
                'address' => '80 Feet Road, Koramangala, Bengaluru 560034',
                'availability' => PartnerAvailabilityStatus::Available,
                'is_active' => true,
            ],
            [
                'code' => 'DP-DEMO-03',
                'name' => 'Praveen Kumar',
                'mobile' => '+919000000103',
                'email' => 'praveen.kumar@naatifresh.test',
                'vehicle' => VehicleType::EvVan,
                'reg' => 'KA-01-NF-1003',
                'address' => 'CMH Road, Ulsoor, Bengaluru 560008',
                'availability' => PartnerAvailabilityStatus::Available,
                'is_active' => true,
            ],
            [
                'code' => 'DP-DEMO-04',
                'name' => 'Harish Shetty',
                'mobile' => '+919000000104',
                'email' => 'harish.shetty@naatifresh.test',
                'vehicle' => VehicleType::Motorcycle,
                'reg' => 'KA-05-NF-1004',
                'address' => '2nd Phase, JP Nagar, Bengaluru 560078',
                'availability' => PartnerAvailabilityStatus::Available,
                'is_active' => true,
            ],
            [
                'code' => 'DP-DEMO-05',
                'name' => 'Kiran Raj',
                'mobile' => '+919000000105',
                'email' => 'kiran.raj@naatifresh.test',
                'vehicle' => VehicleType::Scooter,
                'reg' => 'KA-03-NF-1005',
                'address' => 'New Thippasandra Main Road, Bengaluru 560075',
                'availability' => PartnerAvailabilityStatus::Unavailable,
                'is_active' => false,
            ],
        ];

        $areaIds = $serviceAreas->pluck('id')->all();

        foreach ($defs as $def) {
            $user = User::query()->updateOrCreate(
                ['mobile_number' => $def['mobile']],
                [
                    'name' => $def['name'],
                    'email' => $def['email'],
                    'password' => Hash::make(self::DEV_PASSWORD),
                    'account_status' => $def['is_active'] ? AccountStatus::Active : AccountStatus::Inactive,
                ],
            );

            if (! $user->hasRole(AdminRole::DeliveryPartner->value)) {
                $user->assignRole(AdminRole::DeliveryPartner->value);
            }

            $partner = DeliveryPartner::query()->updateOrCreate(
                ['partner_code' => $def['code']],
                [
                    'user_id' => $user->id,
                    'address' => $def['address'],
                    'profile_photo_path' => null,
                    'vehicle_type' => $def['vehicle'],
                    'vehicle_registration_number' => $def['reg'],
                    'joining_date' => now()->subMonths(6)->toDateString(),
                    'availability_status' => $def['availability'],
                    'auto_assign_enabled' => $def['is_active'],
                    'is_active' => $def['is_active'],
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );

            foreach ($areaIds as $saId) {
                DB::table('delivery_partner_service_area')->updateOrInsert(
                    [
                        'delivery_partner_id' => $partner->id,
                        'service_area_id' => $saId,
                    ],
                    [
                        'assigned_by' => $actor?->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
        }
    }

    /**
     * @return array<string, Category>
     */
    private function seedCategories(?User $actor): array
    {
        $defs = [
            [
                'slug' => 'vegetables',
                'name' => 'Vegetables',
                'name_kn' => 'ತರಕಾರಿಗಳು',
                'description' => 'Daily farm-fresh Indian vegetables harvested every morning from Karnataka partner farms for curries, stir-fries, and sambar.',
                'display_order' => 1,
                'is_featured' => true,
            ],
            [
                'slug' => 'leafy-greens',
                'name' => 'Leafy Greens',
                'name_kn' => 'ಸೊಪ್ಪುಗಳು',
                'description' => 'Crisp, triple-rinsed native greens packed with iron, folate, and vibrant flavour, ideal for palya, dal, and juices.',
                'display_order' => 2,
                'is_featured' => true,
            ],
            [
                'slug' => 'fruits',
                'name' => 'Fruits',
                'name_kn' => 'ಹಣ್ಣುಗಳು',
                'description' => 'Naturally ripened seasonal Indian fruits sourced directly from orchard growers without artificial carbide ripening.',
                'display_order' => 3,
                'is_featured' => true,
            ],
            [
                'slug' => 'roots-and-tubers',
                'name' => 'Roots and Tubers',
                'name_kn' => 'ಬೇರು ಮತ್ತು ಗೆಡ್ಡೆಗಳು',
                'description' => 'Earthy, firm roots and tubers rich in slow-release energy and minerals for roasting, curries, and everyday meals.',
                'display_order' => 4,
                'is_featured' => false,
            ],
            [
                'slug' => 'herbs-and-seasonings',
                'name' => 'Herbs and Seasonings',
                'name_kn' => 'ಮೂಲಿಕೆಗಳು ಮತ್ತು ಮಸಾಲೆಗಳು',
                'description' => 'Aromatic kitchen staples including coriander, curry leaves, mint, ginger, and green chillies for authentic tempering.',
                'display_order' => 5,
                'is_featured' => true,
            ],
            [
                'slug' => 'exotic-vegetables',
                'name' => 'Exotic Vegetables',
                'name_kn' => 'ವಿದೇಶಿ ತರಕಾರಿಗಳು',
                'description' => 'Cool-climate salads and continental favourites grown carefully in Chikkaballapur, Ooty border, and polyhouse clusters.',
                'display_order' => 6,
                'is_featured' => false,
            ],
        ];

        $categories = [];
        foreach ($defs as $def) {
            $categories[$def['slug']] = Category::query()->updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'parent_id' => null,
                    'depth' => 0,
                    'name' => $def['name'],
                    'name_kn' => $def['name_kn'],
                    'description' => $def['description'],
                    'image_path' => null,
                    'display_order' => $def['display_order'],
                    'is_featured' => $def['is_featured'],
                    'is_active' => true,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );
        }

        return $categories;
    }

    /**
     * @param  array<string, Category>  $categories
     * @param  Collection<int, LocalStore>  $stores
     * @param  Collection<int, Agronomist>  $agronomists
     */
    private function seedProductsAndDependents(?User $actor, array $categories, $stores, $agronomists): void
    {
        $catalog = $this->productCatalog();
        $agronomistList = $agronomists->values();

        foreach ($catalog as $index => $def) {
            $category = $categories[$def['category']];
            $unit = UnitOfMeasure::from($def['unit']);

            $verificationState = match (true) {
                $index === 27, $index === 28, $index === 59 => ProductVerificationStatus::Pending,
                $index === 29 => ProductVerificationStatus::RejectedByAdmin,
                default => ProductVerificationStatus::ApprovedByAdmin,
            };
            $isVerified = $verificationState === ProductVerificationStatus::ApprovedByAdmin;

            $product = Product::query()->updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'category_id' => $category->id,
                    'sku' => $def['sku'],
                    'name' => $def['name'],
                    'name_kn' => $def['name_kn'],
                    'short_description' => $def['short'],
                    'description' => $this->buildFullDescription($def),
                    'shelf_life' => $def['shelf_life'],
                    'unit_quantity' => $def['unit_qty'],
                    'unit_of_measure' => $unit,
                    'selling_price_paise' => $def['price'],
                    'actual_price_paise' => $def['mrp'],
                    'cashback_type' => $def['cashback_type'] ?? ProductCashbackType::None,
                    'cashback_value' => $def['cashback_value'] ?? 0,
                    'is_active' => true,
                    'is_featured' => (bool) ($def['featured'] ?? false),
                    'nutrition_serving_basis' => NutritionServingBasis::Per100G,
                    'nutrition_source_note' => 'Verified indicative values per 100 g edible portion (IFCT / Naati Fresh Agronomy).',
                    'nutrition_approved' => $isVerified,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );

            // Variants / pack sizes (2–3 per product)
            foreach ($def['packages'] as $pOrder => $pkg) {
                ProductPackage::query()->updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'quantity' => $pkg['qty'],
                        'unit_of_measure' => $pkg['unit'],
                    ],
                    [
                        'selling_price_paise' => $pkg['price'],
                        'actual_price_paise' => $pkg['mrp'],
                        'is_default' => $pOrder === 0,
                        'display_order' => $pOrder + 1,
                    ],
                );
            }

            // Product highlights (no icons)
            $highlights = [
                ['title' => 'Farm-direct harvest', 'description' => "Sourced from {$def['origin']} within 24 hours of dispatch."],
                ['title' => 'Quality checked', 'description' => 'Hand-sorted and verified for freshness before packing.'],
            ];
            foreach ($highlights as $hOrder => $hl) {
                ProductHighlight::query()->updateOrCreate(
                    ['product_id' => $product->id, 'title' => $hl['title']],
                    [
                        'description' => $hl['description'],
                        'icon_disk' => null,
                        'icon_path' => null,
                        'icon_original_name' => null,
                        'display_order' => $hOrder + 1,
                        'is_active' => true,
                    ],
                );
            }

            // Nutrition facts
            $nutrition = [
                [NutritionType::Calories, $def['kcal'], 'kcal'],
                [NutritionType::Protein, $def['protein'], 'g'],
                [NutritionType::Carbohydrates, $def['carbs'], 'g'],
                [NutritionType::DietaryFibre, $def['fibre'], 'g'],
            ];
            foreach ($nutrition as [$type, $value, $nUnit]) {
                ProductNutritionFact::query()->updateOrCreate(
                    ['product_id' => $product->id, 'nutrition_type' => $type],
                    ['value' => $value, 'unit' => $nUnit],
                );
            }

            // Store inventory (3 products deliberately out of stock for testing)
            $stockQty = ! empty($def['out_of_stock']) ? '0.000' : (string) ($def['stock'] ?? '40.000');
            foreach ($stores as $store) {
                StoreInventory::query()->updateOrCreate(
                    [
                        'local_store_id' => $store->id,
                        'product_id' => $product->id,
                    ],
                    [
                        'quantity_on_hand' => $stockQty,
                        'reserved_quantity' => '0.000',
                        'low_stock_threshold' => '5.000',
                        'is_active' => true,
                        'last_movement_at' => now(),
                        'created_by' => $actor?->id,
                        'updated_by' => $actor?->id,
                    ],
                );
            }

            // 2 recipes per product (images null)
            $recipesForProduct = $this->recipesFor($def, $index);
            foreach ($recipesForProduct as $rOrder => $recDef) {
                $recipe = Recipe::query()->updateOrCreate(
                    ['slug' => $recDef['slug']],
                    [
                        'recipe_code' => $recDef['code'],
                        'title' => $recDef['title'],
                        'thumbnail_disk' => null,
                        'thumbnail_path' => null,
                        'thumbnail_original_name' => null,
                        'short_description' => $recDef['short'],
                        'ingredients' => $recDef['ingredients'],
                        'preparation_steps' => $recDef['steps'],
                        'prep_time_minutes' => $recDef['prep'],
                        'cook_time_minutes' => $recDef['cook'],
                        'servings' => $recDef['servings'],
                        'difficulty' => $recDef['difficulty'],
                        'tags' => $recDef['tags'],
                        'status' => RecipeStatus::Published,
                        'published_at' => now()->subDays($index % 14),
                        'created_by' => $actor?->id,
                        'updated_by' => $actor?->id,
                    ],
                );

                DB::table('product_recipe')->updateOrInsert(
                    [
                        'product_id' => $product->id,
                        'recipe_id' => $recipe->id,
                    ],
                    [
                        'display_order' => $rOrder + 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }

            // Agronomist verification (56 Verified, 3 Pending, 1 Rejected)
            $agronomist = $agronomistList[$index % $agronomistList->count()];
            $verificationState = match (true) {
                $index === 27, $index === 28, $index === 59 => ProductVerificationStatus::Pending,
                $index === 29 => ProductVerificationStatus::RejectedByAdmin,
                default => ProductVerificationStatus::ApprovedByAdmin,
            };

            $isApproved = $verificationState === ProductVerificationStatus::ApprovedByAdmin;
            $isRejected = $verificationState === ProductVerificationStatus::RejectedByAdmin;

            $existingVerification = ProductVerification::query()
                ->where('product_id', $product->id)
                ->where('is_current', true)
                ->first();

            $verificationPayload = [
                'agronomist_id' => $agronomist->id,
                'status' => $verificationState,
                'verified_at' => $isApproved ? now()->subDays(2) : null,
                'verification_note' => match ($verificationState) {
                    ProductVerificationStatus::ApprovedByAdmin => "Inspected batch from {$def['origin']}; moisture, colour, and firmness meet Naati Fresh grade-A standards.",
                    ProductVerificationStatus::Pending => 'Awaiting field agronomist inspection and batch sign-off.',
                    default => 'Batch held back after visual grading showed minor surface blemishes; replacement lot requested.',
                },
                'document_disk' => null,
                'document_path' => null,
                'document_original_name' => null,
                'is_current' => true,
                'assigned_by' => $actor?->id,
                'assigned_at' => now()->subDays(4),
                'assignment_instructions' => 'Verify visual quality, shelf-life estimate, and residue-free compliance.',
                'submitted_by_agronomist_at' => $verificationState === ProductVerificationStatus::Pending ? null : now()->subDays(3),
                'agronomist_decision' => match ($verificationState) {
                    ProductVerificationStatus::ApprovedByAdmin => 'verified',
                    ProductVerificationStatus::RejectedByAdmin => 'needs_review',
                    default => null,
                },
                'agronomist_remarks' => match ($verificationState) {
                    ProductVerificationStatus::ApprovedByAdmin => 'Freshness and texture approved for customer display.',
                    ProductVerificationStatus::RejectedByAdmin => 'Surface bruising observed on sample crates.',
                    default => null,
                },
                'reviewed_by' => ($isApproved || $isRejected) ? $actor?->id : null,
                'reviewed_at' => ($isApproved || $isRejected) ? now()->subDays(2) : null,
                'admin_remarks' => match ($verificationState) {
                    ProductVerificationStatus::ApprovedByAdmin => 'Approved for storefront verification badge.',
                    ProductVerificationStatus::RejectedByAdmin => 'Rejected until fresh farm lot arrives.',
                    default => null,
                },
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ];

            if ($existingVerification !== null) {
                $existingVerification->update($verificationPayload);
            } else {
                ProductVerification::query()->create(array_merge(
                    ['product_id' => $product->id],
                    $verificationPayload,
                ));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function buildFullDescription(array $def): string
    {
        $p1 = "{$def['name']} is harvested fresh from {$def['origin']} and delivered to our Bengaluru hubs within 24 hours so you enjoy peak flavour and nutrition.";
        $p2 = "Storage tip: {$def['storage']} Typical shelf life is {$def['shelf_life']} when stored as recommended.";
        $p3 = "Ideal for everyday Indian kitchens — {$def['uses']}";

        return "{$p1}\n\n{$p2}\n\n{$p3}";
    }

    /**
     * @param  array<string, mixed>  $def
     * @return list<array<string, mixed>>
     */
    private function recipesFor(array $def, int $index): array
    {
        $name = $def['name'];
        $slug = $def['slug'];
        $num = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
        $isFruit = $def['category'] === 'fruits';

        if ($isFruit) {
            return [
                [
                    'code' => "RCP-D{$num}A",
                    'slug' => "fresh-{$slug}-breakfast-bowl",
                    'title' => "Fresh {$name} Breakfast Bowl",
                    'short' => "A wholesome morning bowl featuring ripe {$name}, yoghurt, and roasted seeds.",
                    'ingredients' => [
                        ['name' => "Ripe {$name}, diced", 'quantity' => '2', 'unit' => 'cups'],
                        ['name' => 'Thick curd', 'quantity' => '1', 'unit' => 'cup'],
                        ['name' => 'Honey or jaggery', 'quantity' => '1', 'unit' => 'tbsp'],
                        ['name' => 'Roasted nuts and seeds', 'quantity' => '2', 'unit' => 'tbsp'],
                        ['name' => 'Cardamom powder', 'quantity' => '1', 'unit' => 'pinch'],
                    ],
                    'steps' => [
                        "Rinse and chop {$name} into bite-sized pieces.",
                        'Spoon thick curd into chilled bowls.',
                        "Top with {$name}, roasted nuts, and cardamom.",
                        'Drizzle with honey or jaggery and serve fresh.',
                    ],
                    'prep' => 10,
                    'cook' => 0,
                    'servings' => 2,
                    'difficulty' => RecipeDifficulty::Easy,
                    'tags' => ['breakfast', 'healthy', $slug],
                ],
                [
                    'code' => "RCP-D{$num}B",
                    'slug' => "chilled-{$slug}-smoothie",
                    'title' => "Chilled {$name} Smoothie",
                    'short' => "Naturally sweet blended {$name} smoothie with mint and milk.",
                    'ingredients' => [
                        ['name' => "Fresh {$name}, chopped", 'quantity' => '1.5', 'unit' => 'cups'],
                        ['name' => 'Chilled milk or oat milk', 'quantity' => '1', 'unit' => 'cup'],
                        ['name' => 'Fresh mint leaves', 'quantity' => '4', 'unit' => 'leaves'],
                        ['name' => 'Chia seeds', 'quantity' => '1', 'unit' => 'tsp'],
                        ['name' => 'Ice cubes', 'quantity' => '4', 'unit' => 'cubes'],
                    ],
                    'steps' => [
                        "Add {$name}, milk, and mint leaves to a blender.",
                        'Blend until silky smooth.',
                        'Pour into glasses, garnish with chia seeds, and serve chilled.',
                    ],
                    'prep' => 5,
                    'cook' => 0,
                    'servings' => 2,
                    'difficulty' => RecipeDifficulty::Easy,
                    'tags' => ['drink', 'summer', $slug],
                ],
            ];
        }

        return [
            [
                'code' => "RCP-D{$num}A",
                'slug' => "homestyle-{$slug}-palya",
                'title' => "Homestyle {$name} Palya",
                'short' => "Quick Karnataka-style {$name} stir-fry tempered with mustard seeds, curry leaves, and fresh coconut.",
                'ingredients' => [
                    ['name' => "Fresh {$name}, cleaned and chopped", 'quantity' => '250', 'unit' => 'g'],
                    ['name' => 'Cold-pressed groundnut oil', 'quantity' => '2', 'unit' => 'tsp'],
                    ['name' => 'Mustard seeds', 'quantity' => '1/2', 'unit' => 'tsp'],
                    ['name' => 'Curry leaves', 'quantity' => '1', 'unit' => 'sprig'],
                    ['name' => 'Green chillies, slit', 'quantity' => '2', 'unit' => 'pieces'],
                    ['name' => 'Grated fresh coconut', 'quantity' => '1/4', 'unit' => 'cup'],
                    ['name' => 'Salt', 'quantity' => '', 'unit' => 'to taste'],
                ],
                'steps' => [
                    'Heat oil in a kadai and splutter mustard seeds.',
                    'Add curry leaves and slit green chillies.',
                    "Toss in chopped {$name} and salt; saute on medium heat until tender.",
                    'Finish with freshly grated coconut and serve warm with rice or chapati.',
                ],
                'prep' => 10,
                'cook' => 15,
                'servings' => 3,
                'difficulty' => RecipeDifficulty::Easy,
                'tags' => ['karnataka', 'quick', 'vegetarian', $slug],
            ],
            [
                'code' => "RCP-D{$num}B",
                'slug' => "spiced-{$slug}-sambar-curry",
                'title' => "Spiced {$name} Curry",
                'short' => "Comforting everyday gravy with {$name}, roasted spices, and aromatic tempering.",
                'ingredients' => [
                    ['name' => "Fresh {$name}, chopped", 'quantity' => '300', 'unit' => 'g'],
                    ['name' => 'Medium onion, finely diced', 'quantity' => '1', 'unit' => 'piece'],
                    ['name' => 'Tomatoes, chopped', 'quantity' => '2', 'unit' => 'pieces'],
                    ['name' => 'Ginger-garlic paste', 'quantity' => '1', 'unit' => 'tsp'],
                    ['name' => 'Turmeric and coriander powder', 'quantity' => '1', 'unit' => 'tsp'],
                    ['name' => 'Red chilli powder', 'quantity' => '1/2', 'unit' => 'tsp'],
                    ['name' => 'Oil and fresh coriander', 'quantity' => '2', 'unit' => 'tbsp'],
                ],
                'steps' => [
                    'Heat oil and saute onions until golden.',
                    'Add ginger-garlic paste, tomatoes, and dry spices; cook until oil separates.',
                    "Add {$name} with 1 cup water and simmer until tender.",
                    'Garnish with chopped coriander and serve hot.',
                ],
                'prep' => 12,
                'cook' => 20,
                'servings' => 4,
                'difficulty' => RecipeDifficulty::Medium,
                'tags' => ['curry', 'dinner', 'vegetarian', $slug],
            ],
        ];
    }

    /**
     * 30 realistic Indian produce items (5 per category).
     *
     * @return list<array<string, mixed>>
     */
    private function productCatalog(): array
    {
        return [
            // 1. Vegetables (5)
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-001', 'name' => 'Country Tomato', 'name_kn' => 'ನಾಟಿ ಟೊಮ್ಯಾಟೊ', 'slug' => 'country-tomato',
                'short' => 'Juicy, tangy native tomatoes harvested ripe from Kolar partner farms.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Store stem-side down in a breathable container inside the crisper.',
                'origin' => 'Kolar partner farms, Karnataka', 'uses' => 'essential for rasam, sambar, chutneys, and fresh salads.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 2400, 'mrp' => 3000, 'featured' => true,
                'cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 5,
                'kcal' => '18', 'protein' => '0.9', 'carbs' => '3.9', 'fibre' => '1.2',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 1400, 'mrp' => 1600],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2400, 'mrp' => 3000],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 4500, 'mrp' => 5500],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-002', 'name' => 'Brinjal (Purple)', 'name_kn' => 'ಬದನೆಕಾಯಿ', 'slug' => 'brinjal-purple',
                'short' => 'Tender, glossy purple brinjals with mild sweetness and low seeds.',
                'shelf_life' => '3 to 5 days in the fridge', 'storage' => 'Keep dry in a perforated paper bag in the vegetable tray.',
                'origin' => 'Chikkaballapur partner farms, Karnataka', 'uses' => 'perfect for ennegayi, bhartha, and sambar.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3200, 'mrp' => 3800, 'featured' => true,
                'kcal' => '25', 'protein' => '1.0', 'carbs' => '5.9', 'fibre' => '3.0',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 1800, 'mrp' => 2000],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3200, 'mrp' => 3800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 6000, 'mrp' => 7200],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-003', 'name' => 'Red Onion', 'name_kn' => 'ಈರುಳ್ಳಿ', 'slug' => 'red-onion',
                'short' => 'Crisp, aromatic everyday onions with tight papery skins.',
                'shelf_life' => '2 to 3 weeks in a cool dry basket', 'storage' => 'Store in a ventilated basket away from potatoes and moisture.',
                'origin' => 'Chitradurga & Bagalkot farms, Karnataka', 'uses' => 'the aromatic base for curries, dosas, and raitas.',
                'unit' => 'kg', 'unit_qty' => '1.000', 'price' => 4200, 'mrp' => 5000, 'featured' => true,
                'cashback_type' => ProductCashbackType::Fixed, 'cashback_value' => 500,
                'kcal' => '40', 'protein' => '1.1', 'carbs' => '9.3', 'fibre' => '1.7',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2200, 'mrp' => 2600],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 4200, 'mrp' => 5000],
                    ['qty' => '2.000', 'unit' => 'kg', 'price' => 8000, 'mrp' => 9800],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-004', 'name' => 'Ladies Finger (Bhindi)', 'name_kn' => 'ಬೆಂಡೆಕಾಯಿ', 'slug' => 'ladies-finger',
                'short' => 'Young, snappy green bhindi that cooks non-sticky and sweet.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Wrap loosely in dry kitchen paper before refrigerating.',
                'origin' => 'Ramanagara partner farms, Karnataka', 'uses' => 'great for crispy stir-fries, gojju, and bhindi masala.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3600, 'mrp' => 4200,
                'kcal' => '33', 'protein' => '1.9', 'carbs' => '7.5', 'fibre' => '3.2',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 1900, 'mrp' => 2200],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3600, 'mrp' => 4200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 6800, 'mrp' => 8000],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-005', 'name' => 'French Beans', 'name_kn' => 'ಹುರುಳಿಕಾಯಿ', 'slug' => 'french-beans',
                'short' => 'Crisp, stringless green beans packed with natural crunch.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Store unwashed in a zip pouch with a sheet of tissue.',
                'origin' => 'Kolar & Hoskote farms, Karnataka', 'uses' => 'wonderful in palya, pulao, and mixed vegetable korma.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3800, 'mrp' => 4500,
                'kcal' => '31', 'protein' => '1.8', 'carbs' => '7.0', 'fibre' => '2.7',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 2000, 'mrp' => 2400],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3800, 'mrp' => 4500],
                ],
            ],

            // 2. Leafy Greens (5)
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-001', 'name' => 'Palak (Spinach)', 'name_kn' => 'ಪಾಲಕ್ ಸೊಪ್ಪು', 'slug' => 'palak-spinach',
                'short' => 'Fresh, deep-green palak leaves rich in iron and folate.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Wrap unwashed bunch in damp cotton cloth inside a box.',
                'origin' => 'Mandya partner farms, Karnataka', 'uses' => 'ideal for dal palak, palak paneer, and smoothies.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2200, 'mrp' => 2800, 'featured' => true,
                'kcal' => '23', 'protein' => '2.9', 'carbs' => '3.6', 'fibre' => '2.2',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2200, 'mrp' => 2800],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4000, 'mrp' => 5200],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-002', 'name' => 'Methi (Fenugreek Leaves)', 'name_kn' => 'ಮೆಂತ್ಯ ಸೊಪ್ಪು', 'slug' => 'methi-leaves',
                'short' => 'Fragrant young fenugreek bunches with gentle earthy bitterness.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Pluck excess moisture and keep wrapped in kitchen paper.',
                'origin' => 'Doddaballapur farms, Karnataka', 'uses' => 'delicious in methi thepla, aloo methi, and sambar.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2400, 'mrp' => 3000,
                'kcal' => '49', 'protein' => '4.4', 'carbs' => '6.0', 'fibre' => '1.1',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2400, 'mrp' => 3000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4500, 'mrp' => 5600],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-003', 'name' => 'Amaranthus Green (Dantu)', 'name_kn' => 'ದಂಟಿನ ಸೊಪ್ಪು', 'slug' => 'amaranthus-green',
                'short' => 'Native tender dantu soppu with succulent stems and leaves.',
                'shelf_life' => '2 days in the fridge', 'storage' => 'Refrigerate wrapped in newspaper to prevent wilting.',
                'origin' => 'Mysuru partner farms, Karnataka', 'uses' => 'traditional choice for Karnataka soppu saaru and palya.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2500, 'mrp' => 3000,
                'kcal' => '23', 'protein' => '2.5', 'carbs' => '4.0', 'fibre' => '1.8',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2500, 'mrp' => 3000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4600, 'mrp' => 5800],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-004', 'name' => 'Dill Leaves (Sabsige)', 'name_kn' => 'ಸಬ್ಬಸಿಗೆ ಸೊಪ್ಪು', 'slug' => 'dill-leaves',
                'short' => 'Feathery, aromatic sabsige soppu ideal for traditional breakfasts.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Store loosely in an airtight container lined with tissue.',
                'origin' => 'Kolar partner farms, Karnataka', 'uses' => 'a favourite in akki roti, ragi roti, and lentil curries.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2000, 'mrp' => 2500,
                'kcal' => '43', 'protein' => '3.5', 'carbs' => '7.0', 'fibre' => '2.1',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2000, 'mrp' => 2500],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 3600, 'mrp' => 4800],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-005', 'name' => 'Red Amaranthus', 'name_kn' => 'ಕೆಂಪು ದಂಟು', 'slug' => 'red-amaranthus',
                'short' => 'Vibrant ruby-stemmed amaranthus rich in natural antioxidants.',
                'shelf_life' => '2 days in the fridge', 'storage' => 'Keep dry in a breathable bag in the crisper drawer.',
                'origin' => 'Mandya partner farms, Karnataka', 'uses' => 'adds colour and nutrition to dal, stir-fry, and thoran.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2600, 'mrp' => 3200, 'out_of_stock' => true,
                'kcal' => '25', 'protein' => '2.6', 'carbs' => '4.2', 'fibre' => '2.0',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2600, 'mrp' => 3200],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4800, 'mrp' => 6000],
                ],
            ],

            // 3. Fruits (5)
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-001', 'name' => 'Alphonso Mango', 'name_kn' => 'ಆಲ್ಫೋನ್ಸೋ ಮಾವು', 'slug' => 'alphonso-mango',
                'short' => 'Naturally ripened, fragrant golden mangoes bursting with sweetness.',
                'shelf_life' => '3 to 5 days at room temperature', 'storage' => 'Ripen at room temperature; chill ripe fruit for up to 2 days.',
                'origin' => 'Ramanagara & Ratnagiri partner orchards', 'uses' => 'delicious fresh, in smoothies, aamras, and desserts.',
                'unit' => 'kg', 'unit_qty' => '1.000', 'price' => 24000, 'mrp' => 28000, 'featured' => true,
                'cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 8,
                'kcal' => '60', 'protein' => '0.8', 'carbs' => '15.0', 'fibre' => '1.6',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 12500, 'mrp' => 14500],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 24000, 'mrp' => 28000],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-002', 'name' => 'Yelakki Banana', 'name_kn' => 'ಏಲಕ್ಕಿ ಬಾಳೆಹಣ್ಣು', 'slug' => 'yelakki-banana',
                'short' => 'Sweet, aromatic small bananas loved across Bengaluru households.',
                'shelf_life' => '3 to 4 days at room temperature', 'storage' => 'Hang in a cool, airy spot away from direct sunlight.',
                'origin' => 'Mandya & Nanjangud farms, Karnataka', 'uses' => 'perfect for snacking, breakfast bowls, and prasadam.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 5200, 'mrp' => 6000, 'featured' => true,
                'kcal' => '89', 'protein' => '1.1', 'carbs' => '22.8', 'fibre' => '2.6',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 5200, 'mrp' => 6000],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 9800, 'mrp' => 11500],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-003', 'name' => 'Pomegranate (Bhagwa)', 'name_kn' => 'ದಾಳಿಂಬೆ', 'slug' => 'pomegranate-bhagwa',
                'short' => 'Ruby-red juicy arils with soft seeds and balanced sweetness.',
                'shelf_life' => '7 to 10 days in the fridge', 'storage' => 'Store whole fruits cool and dry or refrigerate arils airtight.',
                'origin' => 'Koppal & Bagalkot orchards, Karnataka', 'uses' => 'great for juicing, salads, raita, and snack bowls.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 9500, 'mrp' => 11500,
                'kcal' => '83', 'protein' => '1.7', 'carbs' => '18.7', 'fibre' => '4.0',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 9500, 'mrp' => 11500],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 18500, 'mrp' => 22000],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-004', 'name' => 'Papaya (Red Lady)', 'name_kn' => 'ಪಪ್ಪಾಯಿ', 'slug' => 'papaya-red-lady',
                'short' => 'Sweet, buttery orange flesh rich in vitamin C and enzymes.',
                'shelf_life' => '3 to 4 days once ripe', 'storage' => 'Ripen at room temperature; refrigerate once cut.',
                'origin' => 'Tumakuru partner farms, Karnataka', 'uses' => 'ideal for morning fruit plates, smoothies, and chaats.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 6500, 'mrp' => 7800,
                'kcal' => '43', 'protein' => '0.5', 'carbs' => '10.8', 'fibre' => '1.7',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 6500, 'mrp' => 7800],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 12400, 'mrp' => 15000],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-005', 'name' => 'Guava (White)', 'name_kn' => 'ಸೀಬೆಹಣ್ಣು', 'slug' => 'guava-white',
                'short' => 'Crisp, aromatic guavas packed with fibre and vitamin C.',
                'shelf_life' => '3 to 5 days in the fridge', 'storage' => 'Keep at room temperature until slightly fragrant, then chill.',
                'origin' => 'Chikkaballapur orchards, Karnataka', 'uses' => 'classic snack with rock salt and chilli powder or fresh juice.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 4500, 'mrp' => 5500, 'out_of_stock' => true,
                'kcal' => '68', 'protein' => '2.6', 'carbs' => '14.3', 'fibre' => '5.4',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 4500, 'mrp' => 5500],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 8600, 'mrp' => 10500],
                ],
            ],

            // 4. Roots and Tubers (5)
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-001', 'name' => 'Potato', 'name_kn' => 'ಆಲೂಗಡ್ಡೆ', 'slug' => 'potato',
                'short' => 'Firm, thin-skinned everyday potatoes ideal for boiling and roasting.',
                'shelf_life' => '2 to 3 weeks in a cool dark place', 'storage' => 'Store in a cool, dark ventilated basket away from onions.',
                'origin' => 'Hassan partner farms, Karnataka', 'uses' => 'must-have for masala dosa, aloo palya, and curries.',
                'unit' => 'kg', 'unit_qty' => '1.000', 'price' => 3400, 'mrp' => 4000, 'featured' => true,
                'kcal' => '77', 'protein' => '2.0', 'carbs' => '17.5', 'fibre' => '2.2',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 1800, 'mrp' => 2200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 3400, 'mrp' => 4000],
                    ['qty' => '2.000', 'unit' => 'kg', 'price' => 6400, 'mrp' => 7800],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-002', 'name' => 'Ooty Carrot', 'name_kn' => 'ಕ್ಯಾರೆಟ್', 'slug' => 'ooty-carrot',
                'short' => 'Bright orange, sweet, crunchy carrots loaded with beta-carotene.',
                'shelf_life' => '6 to 8 days in the fridge', 'storage' => 'Store trimmed in a damp bag inside the crisper drawer.',
                'origin' => 'Nilgiri & Chikkaballapur farms, Karnataka', 'uses' => 'lovely in kosambari, halwa, sambar, and stir-fries.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3500, 'mrp' => 4200,
                'cashback_type' => ProductCashbackType::Fixed, 'cashback_value' => 300,
                'kcal' => '41', 'protein' => '0.9', 'carbs' => '9.6', 'fibre' => '2.8',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 1900, 'mrp' => 2200],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3500, 'mrp' => 4200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 6600, 'mrp' => 8000],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-003', 'name' => 'Beetroot', 'name_kn' => 'ಬೀಟ್ರೂಟ್', 'slug' => 'beetroot',
                'short' => 'Deep crimson, sweet earthy beetroots rich in natural nitrates.',
                'shelf_life' => '7 to 10 days in the fridge', 'storage' => 'Keep unwashed with leaves trimmed in a cool crisper.',
                'origin' => 'Kolar partner farms, Karnataka', 'uses' => 'superb for poriyal, juices, roasted salads, and parathas.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 2800, 'mrp' => 3400,
                'kcal' => '43', 'protein' => '1.6', 'carbs' => '9.6', 'fibre' => '2.8',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2800, 'mrp' => 3400],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 5200, 'mrp' => 6400],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-004', 'name' => 'White Radish (Mullangi)', 'name_kn' => 'ಮೂಲಂಗಿ', 'slug' => 'white-radish',
                'short' => 'Crisp, mildly peppery radishes harvested young and juicy.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Remove leafy tops and refrigerate in a sealed pouch.',
                'origin' => 'Tumakuru partner farms, Karnataka', 'uses' => 'popular in sambar, mooli paratha, and fresh salads.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 2400, 'mrp' => 3000,
                'kcal' => '16', 'protein' => '0.7', 'carbs' => '3.4', 'fibre' => '1.6',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2400, 'mrp' => 3000],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 4400, 'mrp' => 5600],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-005', 'name' => 'Sweet Potato', 'name_kn' => 'ಗೆಣಸು', 'slug' => 'sweet-potato',
                'short' => 'Naturally sweet tubers packed with fibre and complex carbs.',
                'shelf_life' => '1 to 2 weeks in a cool dry spot', 'storage' => 'Store outside the fridge in a cool, dark basket.',
                'origin' => 'Belagavi partner farms, Karnataka', 'uses' => 'wonderful boiled, roasted, or tossed in festive chaat.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3600, 'mrp' => 4200,
                'kcal' => '86', 'protein' => '1.6', 'carbs' => '20.1', 'fibre' => '3.0',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3600, 'mrp' => 4200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 6800, 'mrp' => 8000],
                ],
            ],

            // 5. Herbs and Seasonings (5)
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-001', 'name' => 'Coriander Leaves', 'name_kn' => 'ಕೊತ್ತಂಬರಿ ಸೊಪ್ಪು', 'slug' => 'coriander-leaves',
                'short' => 'Highly aromatic fresh dhania bunches for chutneys and garnishes.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Wrap roots in damp paper and place in an airtight box.',
                'origin' => 'Kolar & Malur farms, Karnataka', 'uses' => 'indispensable for green chutney, garnish, and rasam.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 1500, 'mrp' => 2000, 'featured' => true,
                'kcal' => '23', 'protein' => '2.1', 'carbs' => '3.7', 'fibre' => '2.8',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 1500, 'mrp' => 2000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 2800, 'mrp' => 3800],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-002', 'name' => 'Curry Leaves', 'name_kn' => 'ಕರಿಬೇವು', 'slug' => 'curry-leaves',
                'short' => 'Fragrant fresh curry leaf sprigs for authentic South Indian tempering.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Strip leaves onto dry tissue inside a sealed container.',
                'origin' => 'Ramanagara partner farms, Karnataka', 'uses' => 'essential for tadka, chutney pudi, and buttermilk.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 1200, 'mrp' => 1600,
                'kcal' => '108', 'protein' => '6.1', 'carbs' => '18.7', 'fibre' => '6.4',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 1200, 'mrp' => 1600],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 2200, 'mrp' => 3000],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-003', 'name' => 'Mint Leaves (Pudina)', 'name_kn' => 'ಪುದೀನ', 'slug' => 'mint-leaves',
                'short' => 'Cooling, crisp pudina bunches bursting with fresh aroma.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Wrap loosely in damp cloth and store in the crisper.',
                'origin' => 'Doddaballapur farms, Karnataka', 'uses' => 'great for pulao, pani puri, mojitos, and chutney.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 1400, 'mrp' => 1800,
                'kcal' => '44', 'protein' => '3.3', 'carbs' => '8.4', 'fibre' => '6.8',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 1400, 'mrp' => 1800],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 2600, 'mrp' => 3400],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-004', 'name' => 'Fresh Ginger', 'name_kn' => 'ಶುಂಠಿ', 'slug' => 'fresh-ginger',
                'short' => 'Zesty, thin-skinned young ginger roots with rich oil aroma.',
                'shelf_life' => '1 to 2 weeks in the fridge', 'storage' => 'Keep unwashed in a dry paper bag in the crisper.',
                'origin' => 'Shivamogga & Hassan farms, Karnataka', 'uses' => 'perfect for masala chai, kashaya, and everyday cooking.',
                'unit' => 'kg', 'unit_qty' => '0.250', 'price' => 4500, 'mrp' => 5500,
                'kcal' => '80', 'protein' => '1.8', 'carbs' => '17.8', 'fibre' => '2.0',
                'packages' => [
                    ['qty' => '0.100', 'unit' => 'kg', 'price' => 2000, 'mrp' => 2400],
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 4500, 'mrp' => 5500],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 8600, 'mrp' => 10500],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-005', 'name' => 'Green Chilli (Guntur)', 'name_kn' => 'ಹಸಿರು ಮೆಣಸಿನಕಾಯಿ', 'slug' => 'green-chilli',
                'short' => 'Crisp, bright green chillies with lively balanced heat.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Remove stems and store dry in a lined airtight box.',
                'origin' => 'Kolar partner farms, Karnataka', 'uses' => 'gives crisp heat to chutneys, upma, and stir-fries.',
                'unit' => 'kg', 'unit_qty' => '0.250', 'price' => 2400, 'mrp' => 3000,
                'kcal' => '40', 'protein' => '1.9', 'carbs' => '8.8', 'fibre' => '1.5',
                'packages' => [
                    ['qty' => '0.100', 'unit' => 'kg', 'price' => 1100, 'mrp' => 1400],
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 2400, 'mrp' => 3000],
                ],
            ],

            // 6. Exotic Vegetables (5)
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-001', 'name' => 'Broccoli', 'name_kn' => 'ಬ್ರೊಕೊಲಿ', 'slug' => 'broccoli',
                'short' => 'Tight, emerald broccoli florets grown in cool polyhouse clusters.',
                'shelf_life' => '3 to 5 days in the fridge', 'storage' => 'Store loosely wrapped in a perforated bag in the crisper.',
                'origin' => 'Chikkaballapur polyhouse farms, Karnataka', 'uses' => 'ideal for steaming, stir-fries, soups, and roasted bowls.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 6800, 'mrp' => 8200, 'featured' => true,
                'cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 5,
                'kcal' => '34', 'protein' => '2.8', 'carbs' => '6.6', 'fibre' => '2.6',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 6800, 'mrp' => 8200],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 12900, 'mrp' => 15800],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-002', 'name' => 'Red Capsicum', 'name_kn' => 'ಕೆಂಪು ದೊಣ್ಣ ಮೆಣಸಿನಕಾಯಿ', 'slug' => 'red-capsicum',
                'short' => 'Thick-walled, sweet crimson bell peppers packed with vitamin C.',
                'shelf_life' => '5 to 6 days in the fridge', 'storage' => 'Keep dry inside the crisper drawer.',
                'origin' => 'Hoskote polyhouse farms, Karnataka', 'uses' => 'brilliant for fajitas, pasta, paneer tikka, and salads.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 8800, 'mrp' => 10500,
                'kcal' => '31', 'protein' => '1.0', 'carbs' => '6.0', 'fibre' => '2.1',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 4600, 'mrp' => 5500],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 8800, 'mrp' => 10500],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-003', 'name' => 'Green Zucchini', 'name_kn' => 'ಜುಕಿನಿ', 'slug' => 'green-zucchini',
                'short' => 'Tender, glossy green zucchini with delicate nutty flavour.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Store unwashed in a breathable produce bag.',
                'origin' => 'Chikkaballapur polyhouse farms, Karnataka', 'uses' => 'tasty grilled, sautéed, spiralised, or in curries.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 5500, 'mrp' => 6800,
                'kcal' => '17', 'protein' => '1.2', 'carbs' => '3.1', 'fibre' => '1.0',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 5500, 'mrp' => 6800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 10500, 'mrp' => 13000],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-004', 'name' => 'Iceberg Lettuce', 'name_kn' => 'ಲೆಟ್ಯೂಸ್', 'slug' => 'iceberg-lettuce',
                'short' => 'Crisp, hydrating salad lettuce with tight crunchy heads.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Wrap in paper towel inside a zip bag to keep leaves snappy.',
                'origin' => 'Ooty border & Kolar farms, Karnataka', 'uses' => 'perfect for burgers, wraps, and crunchy garden salads.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 5200, 'mrp' => 6500,
                'kcal' => '14', 'protein' => '0.9', 'carbs' => '3.0', 'fibre' => '1.2',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 5200, 'mrp' => 6500],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 9800, 'mrp' => 12500],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-005', 'name' => 'Baby Corn', 'name_kn' => 'ಬೇಬಿ ಕಾರ್ನ್', 'slug' => 'baby-corn',
                'short' => 'Sweet, tender peeled baby corn spears ready to toss in a wok.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Keep chilled in a covered container lined with dry tissue.',
                'origin' => 'Malur partner farms, Karnataka', 'uses' => 'popular in manchurian, stir-fries, and pulao.',
                'unit' => 'pack', 'unit_qty' => '1.000', 'price' => 4200, 'mrp' => 5000, 'out_of_stock' => true,
                'kcal' => '26', 'protein' => '2.1', 'carbs' => '5.4', 'fibre' => '2.0',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'pack', 'price' => 4200, 'mrp' => 5000],
                    ['qty' => '2.000', 'unit' => 'pack', 'price' => 7900, 'mrp' => 9600],
                ],
            ],

            // 1. Vegetables — additional (5)
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-006', 'name' => 'Cucumber', 'name_kn' => 'ಸೌತೆಕಾಯಿ', 'slug' => 'cucumber',
                'short' => 'Cool, hydrating green cucumbers with crisp skin and tender seeds.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Store dry in a breathable bag inside the vegetable crisper.',
                'origin' => 'Kolar partner farms, Karnataka', 'uses' => 'refreshing in kosambari, salads, raitas, and detox water.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 2200, 'mrp' => 2800, 'featured' => true,
                'kcal' => '15', 'protein' => '0.7', 'carbs' => '3.6', 'fibre' => '0.5',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 1200, 'mrp' => 1500],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2200, 'mrp' => 2800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 4000, 'mrp' => 5200],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-007', 'name' => 'Bottle Gourd (Sorekayi)', 'name_kn' => 'ಸೋರೆಕಾಯಿ', 'slug' => 'bottle-gourd',
                'short' => 'Young, pale-green sorekayi with soft flesh and gentle sweetness.',
                'shelf_life' => '4 to 6 days in the fridge', 'storage' => 'Keep whole in a cool dry spot or wrap cut ends in cling film.',
                'origin' => 'Mandya partner farms, Karnataka', 'uses' => 'great for kootu, dal, halwa, and light everyday curries.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 3600, 'mrp' => 4400,
                'kcal' => '14', 'protein' => '0.6', 'carbs' => '3.4', 'fibre' => '0.5',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 3600, 'mrp' => 4400],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 6800, 'mrp' => 8400],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-008', 'name' => 'Cabbage', 'name_kn' => 'ಎಲೆಕೋಸು', 'slug' => 'cabbage',
                'short' => 'Tightly packed, crisp green cabbage heads harvested fresh.',
                'shelf_life' => '6 to 8 days in the fridge', 'storage' => 'Keep unwashed in a perforated produce bag in the crisper.',
                'origin' => 'Chikkaballapur partner farms, Karnataka', 'uses' => 'ideal for palya, poriyal, stir-fries, and crunchy slaws.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 2800, 'mrp' => 3500,
                'kcal' => '25', 'protein' => '1.3', 'carbs' => '5.8', 'fibre' => '2.5',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 2800, 'mrp' => 3500],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 5200, 'mrp' => 6600],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-009', 'name' => 'Cauliflower', 'name_kn' => 'ಹೂಕೋಸು', 'slug' => 'cauliflower',
                'short' => 'Clean, ivory-white cauliflower heads with tight tender florets.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Store loosely wrapped with florets facing up in the crisper.',
                'origin' => 'Hoskote & Kolar farms, Karnataka', 'uses' => 'popular in gobi manchurian, aloo gobi, and pulao.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 3800, 'mrp' => 4600,
                'kcal' => '25', 'protein' => '1.9', 'carbs' => '5.0', 'fibre' => '2.0',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 3800, 'mrp' => 4600],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 7200, 'mrp' => 8800],
                ],
            ],
            [
                'category' => 'vegetables', 'sku' => 'NF-VEG-010', 'name' => 'Drumstick', 'name_kn' => 'ನುಗ್ಗೆಕಾಯಿ', 'slug' => 'drumstick',
                'short' => 'Tender, meaty green drumsticks prized for their aroma and minerals.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Cut into lengths and store in an airtight box lined with tissue.',
                'origin' => 'Ramanagara partner farms, Karnataka', 'uses' => 'indispensable for sambar, avial, and traditional gravies.',
                'unit' => 'kg', 'unit_qty' => '0.250', 'price' => 3400, 'mrp' => 4200,
                'kcal' => '37', 'protein' => '2.1', 'carbs' => '8.5', 'fibre' => '3.2',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 3400, 'mrp' => 4200],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 6400, 'mrp' => 8000],
                ],
            ],

            // 2. Leafy Greens — additional (5)
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-006', 'name' => 'Gongura (Sorrel Leaves)', 'name_kn' => 'ಪುಂಡಿ ಸೊಪ್ಪು', 'slug' => 'gongura-leaves',
                'short' => 'Tangy, bright sorrel bunches loved for bold coastal and Deccan flavours.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Wrap dry unwashed leaves in kitchen paper inside a container.',
                'origin' => 'Ballari & Raichur partner farms, Karnataka', 'uses' => 'classic for gongura pachadi, pappu, and tangy rice.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2400, 'mrp' => 3000,
                'kcal' => '22', 'protein' => '2.0', 'carbs' => '3.2', 'fibre' => '2.9',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2400, 'mrp' => 3000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4400, 'mrp' => 5600],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-007', 'name' => 'Malabar Spinach (Basale Soppu)', 'name_kn' => 'ಬಸಳೆ ಸೊಪ್ಪು', 'slug' => 'malabar-spinach',
                'short' => 'Succulent, glossy basale leaves and tender stems rich in iron.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Keep wrapped in damp cotton cloth inside the crisper.',
                'origin' => 'Dakshina Kannada & Mysuru farms, Karnataka', 'uses' => 'wonderful in basale gassi, sambar, and dal.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2600, 'mrp' => 3200,
                'kcal' => '19', 'protein' => '1.8', 'carbs' => '3.4', 'fibre' => '2.1',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2600, 'mrp' => 3200],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4800, 'mrp' => 6000],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-008', 'name' => 'Spring Onion Greens', 'name_kn' => 'ಹಸಿ ಈರುಳ್ಳಿ ಸೊಪ್ಪು', 'slug' => 'spring-onion-greens',
                'short' => 'Crisp green onion stalks with mild sweetness and fresh crunch.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Store upright with roots wrapped in damp paper inside a bag.',
                'origin' => 'Kolar & Doddaballapur farms, Karnataka', 'uses' => 'perfect for fried rice, soups, noodles, and garnish.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2200, 'mrp' => 2800,
                'kcal' => '32', 'protein' => '1.8', 'carbs' => '7.3', 'fibre' => '2.6',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2200, 'mrp' => 2800],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4000, 'mrp' => 5200],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-009', 'name' => 'Mustard Greens', 'name_kn' => 'ಸಾಸಿವೆ ಸೊಪ್ಪು', 'slug' => 'mustard-greens',
                'short' => 'Peppery, vibrant green mustard leaves harvested young for tenderness.',
                'shelf_life' => '2 to 3 days in the fridge', 'storage' => 'Keep unwashed in a breathable pouch with dry tissue.',
                'origin' => 'Belagavi & Tumakuru farms, Karnataka', 'uses' => 'great for sarson ka saag, stir-fries, and earthy dals.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2800, 'mrp' => 3500, 'out_of_stock' => true,
                'kcal' => '27', 'protein' => '2.9', 'carbs' => '4.7', 'fibre' => '3.2',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2800, 'mrp' => 3500],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 5200, 'mrp' => 6600],
                ],
            ],
            [
                'category' => 'leafy-greens', 'sku' => 'NF-LFY-010', 'name' => 'Moringa Leaves', 'name_kn' => 'ನುಗ್ಗೆ ಸೊಪ್ಪು', 'slug' => 'moringa-leaves',
                'short' => 'Nutrient-dense tender moringa sprigs packed with iron and calcium.',
                'shelf_life' => '2 days in the fridge', 'storage' => 'Wrap sprigs in dry paper towel inside an airtight box.',
                'origin' => 'Mandya & Ramanagara farms, Karnataka', 'uses' => 'delicious in palya, rasam, adai, and soups.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2500, 'mrp' => 3000,
                'kcal' => '64', 'protein' => '9.4', 'carbs' => '8.3', 'fibre' => '2.0',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2500, 'mrp' => 3000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 4600, 'mrp' => 5600],
                ],
            ],

            // 3. Fruits — additional (5)
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-006', 'name' => 'Watermelon', 'name_kn' => 'ಕಲ್ಲಂಗಡಿ ಹಣ್ಣು', 'slug' => 'watermelon',
                'short' => 'Juicy, deep-red seed-light watermelons bursting with summer hydration.',
                'shelf_life' => '5 to 7 days uncut', 'storage' => 'Keep whole fruit cool; refrigerate cut pieces airtight for 2 days.',
                'origin' => 'Kolar & Mysuru partner orchards, Karnataka', 'uses' => 'refreshing fresh slices, juices, and summer fruit salads.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 6500, 'mrp' => 8000, 'featured' => true,
                'kcal' => '30', 'protein' => '0.6', 'carbs' => '7.6', 'fibre' => '0.4',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 6500, 'mrp' => 8000],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 12400, 'mrp' => 15200],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-007', 'name' => 'Sapota (Chikoo)', 'name_kn' => 'ಸಪೋಟ (ಚಿಕ್ಕು)', 'slug' => 'sapota-chikoo',
                'short' => 'Honey-sweet, malty chikoo harvested mature from Karnataka orchards.',
                'shelf_life' => '3 to 4 days at room temperature', 'storage' => 'Ripen at room temperature; chill ripe fruits for 2 days.',
                'origin' => 'Dharwad & Chikkaballapur orchards, Karnataka', 'uses' => 'classic for milkshakes, ice creams, and fresh snacking.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 4200, 'mrp' => 5000,
                'kcal' => '83', 'protein' => '0.4', 'carbs' => '20.0', 'fibre' => '5.3',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 4200, 'mrp' => 5000],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 8000, 'mrp' => 9600],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-008', 'name' => 'Nagpur Orange', 'name_kn' => 'ಕಿತ್ತಳೆ ಹಣ್ಣು', 'slug' => 'nagpur-orange',
                'short' => 'Easy-peel, sweet-tart citrus oranges loaded with vitamin C.',
                'shelf_life' => '6 to 8 days in the fridge', 'storage' => 'Store in a cool airy basket or inside the crisper drawer.',
                'origin' => 'Partner citrus growers (Nagpur & North Karnataka)', 'uses' => 'wonderful fresh, juiced, or tossed into salads.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 4800, 'mrp' => 5800,
                'kcal' => '47', 'protein' => '0.9', 'carbs' => '11.8', 'fibre' => '2.4',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 4800, 'mrp' => 5800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 9200, 'mrp' => 11200],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-009', 'name' => 'Green Seedless Grapes', 'name_kn' => 'ಹಸಿರು ದ್ರಾಕ್ಷಿ', 'slug' => 'green-seedless-grapes',
                'short' => 'Crisp, juicy seedless green grapes with sweet balanced tang.',
                'shelf_life' => '4 to 6 days in the fridge', 'storage' => 'Keep unwashed in a vented box inside the coldest shelf.',
                'origin' => 'Vijayapura & Bagalkot vineyards, Karnataka', 'uses' => 'snacking, fruit chaat, yoghurt bowls, and fresh juice.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 6200, 'mrp' => 7500,
                'cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 5,
                'kcal' => '69', 'protein' => '0.7', 'carbs' => '18.1', 'fibre' => '0.9',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 6200, 'mrp' => 7500],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 11800, 'mrp' => 14500],
                ],
            ],
            [
                'category' => 'fruits', 'sku' => 'NF-FRT-010', 'name' => 'Pineapple', 'name_kn' => 'ಅನಾನಸ್', 'slug' => 'pineapple',
                'short' => 'Fragrant, golden tropical pineapples with bright tangy sweetness.',
                'shelf_life' => '3 to 5 days uncut', 'storage' => 'Keep whole on the counter; refrigerate cut chunks airtight.',
                'origin' => 'Shivamogga & Uttara Kannada farms, Karnataka', 'uses' => 'tasty fresh, grilled, in gojju, and smoothies.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 7800, 'mrp' => 9500,
                'kcal' => '50', 'protein' => '0.5', 'carbs' => '13.1', 'fibre' => '1.4',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 7800, 'mrp' => 9500],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 14900, 'mrp' => 18200],
                ],
            ],

            // 4. Roots and Tubers — additional (5)
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-006', 'name' => 'Elephant Foot Yam', 'name_kn' => 'ಸುವರ್ಣಗೆಡ್ಡೆ', 'slug' => 'elephant-foot-yam',
                'short' => 'Firm, hearty suran tubers with clean nutty flavour when cooked.',
                'shelf_life' => '1 to 2 weeks in a cool dry spot', 'storage' => 'Store whole in a ventilated dry basket away from moisture.',
                'origin' => 'Mysuru & Mandya partner farms, Karnataka', 'uses' => 'classic for yam fry, sambar, avial, and festive curries.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3800, 'mrp' => 4600,
                'kcal' => '118', 'protein' => '1.5', 'carbs' => '27.9', 'fibre' => '4.1',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3800, 'mrp' => 4600],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 7200, 'mrp' => 8800],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-007', 'name' => 'Turnip', 'name_kn' => 'ಟರ್ನಿಪ್', 'slug' => 'turnip',
                'short' => 'Smooth, mild white-and-purple turnips with delicate crunch.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Store unwashed in a perforated bag in the crisper.',
                'origin' => 'Chikkaballapur partner farms, Karnataka', 'uses' => 'great roasted, simmered in curries, or pickled.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3000, 'mrp' => 3800,
                'kcal' => '28', 'protein' => '0.9', 'carbs' => '6.4', 'fibre' => '1.8',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3000, 'mrp' => 3800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 5600, 'mrp' => 7200],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-008', 'name' => 'Colocasia (Arvi)', 'name_kn' => 'ಕೆಸುವಿನ ಗೆಡ್ಡೆ', 'slug' => 'colocasia-arvi',
                'short' => 'Fresh, firm arvi tubers that turn creamy and rich when cooked.',
                'shelf_life' => '5 to 7 days in a cool dry spot', 'storage' => 'Keep in a dry, airy paper bag outside the refrigerator.',
                'origin' => 'Hassan & Shivamogga farms, Karnataka', 'uses' => 'popular for crispy arvi fry, sambar, and tamarind gravies.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 3400, 'mrp' => 4200,
                'kcal' => '112', 'protein' => '1.5', 'carbs' => '26.5', 'fibre' => '4.1',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 3400, 'mrp' => 4200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 6400, 'mrp' => 8000],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-009', 'name' => 'Sambar Onion (Shallots)', 'name_kn' => 'ಸಾಂಬಾರ್ ಈರುಳ್ಳಿ', 'slug' => 'sambar-onion',
                'short' => 'Sweet, aromatic small shallots essential for authentic sambar.',
                'shelf_life' => '2 to 3 weeks in a cool dry basket', 'storage' => 'Store in an open mesh bag away from direct sunlight.',
                'origin' => 'Mysuru & Chamarajanagar farms, Karnataka', 'uses' => 'must-have for sambar, rasam, chutneys, and kara kuzhambu.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 4800, 'mrp' => 5800,
                'cashback_type' => ProductCashbackType::Fixed, 'cashback_value' => 400,
                'kcal' => '72', 'protein' => '2.5', 'carbs' => '16.8', 'fibre' => '3.2',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 2500, 'mrp' => 3000],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 4800, 'mrp' => 5800],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 9200, 'mrp' => 11200],
                ],
            ],
            [
                'category' => 'roots-and-tubers', 'sku' => 'NF-ROT-010', 'name' => 'Knol Khol (Navilukosu)', 'name_kn' => 'ನವಿಲುಕೋಸು', 'slug' => 'knol-khol',
                'short' => 'Crisp, juicy navilukosu bulbs with mildly sweet cabbage-like crunch.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Remove leafy stems and refrigerate in a perforated pouch.',
                'origin' => 'Kolar & Chikkaballapur farms, Karnataka', 'uses' => 'delicious in Karnataka sambar, palya, and vegetable stew.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 2600, 'mrp' => 3200,
                'kcal' => '27', 'protein' => '1.7', 'carbs' => '6.2', 'fibre' => '3.6',
                'packages' => [
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 2600, 'mrp' => 3200],
                    ['qty' => '1.000', 'unit' => 'kg', 'price' => 4800, 'mrp' => 6000],
                ],
            ],

            // 5. Herbs and Seasonings — additional (5)
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-006', 'name' => 'Lemon', 'name_kn' => 'ನಿಂಬೆಹಣ್ಣು', 'slug' => 'lemon',
                'short' => 'Thin-skinned, juicy yellow lemons packed with fresh citrus zest.',
                'shelf_life' => '1 to 2 weeks in the fridge', 'storage' => 'Store in a sealed zip bag inside the crisper drawer.',
                'origin' => 'Vijayapura & Tumakuru farms, Karnataka', 'uses' => 'essential for lemon rice, rasam, chutneys, and fresh lime soda.',
                'unit' => 'piece', 'unit_qty' => '4.000', 'price' => 2400, 'mrp' => 3000,
                'kcal' => '29', 'protein' => '1.1', 'carbs' => '9.3', 'fibre' => '2.8',
                'packages' => [
                    ['qty' => '4.000', 'unit' => 'piece', 'price' => 2400, 'mrp' => 3000],
                    ['qty' => '8.000', 'unit' => 'piece', 'price' => 4400, 'mrp' => 5600],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-007', 'name' => 'Fresh Turmeric', 'name_kn' => 'ಹಸಿ ಅರಿಶಿನ', 'slug' => 'fresh-turmeric',
                'short' => 'Bright orange, aromatic raw turmeric rhizomes rich in curcumin.',
                'shelf_life' => '1 to 2 weeks in the fridge', 'storage' => 'Store unwashed in a dry paper bag inside the crisper.',
                'origin' => 'Chamarajanagar & Erode border farms', 'uses' => 'great for golden milk, pickles, kashaya, and herbal teas.',
                'unit' => 'kg', 'unit_qty' => '0.250', 'price' => 4200, 'mrp' => 5200,
                'kcal' => '312', 'protein' => '9.7', 'carbs' => '67.1', 'fibre' => '22.7',
                'packages' => [
                    ['qty' => '0.100', 'unit' => 'kg', 'price' => 1900, 'mrp' => 2400],
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 4200, 'mrp' => 5200],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-008', 'name' => 'Lemongrass', 'name_kn' => 'ಮಜ್ಜಿಗೆ ಹುಲ್ಲು', 'slug' => 'lemongrass',
                'short' => 'Fragrant lemony grass stalks ideal for herbal infusions and Asian dishes.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Wrap tightly in damp paper inside a sealed produce bag.',
                'origin' => 'Kodagu & Ramanagara farms, Karnataka', 'uses' => 'perfect for herbal tea, Thai curries, soups, and kadha.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 2000, 'mrp' => 2500,
                'kcal' => '99', 'protein' => '1.8', 'carbs' => '25.3', 'fibre' => '0.0',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 2000, 'mrp' => 2500],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 3600, 'mrp' => 4600],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-009', 'name' => 'Garlic', 'name_kn' => 'ಬೆಳ್ಳುಳ್ಳಿ', 'slug' => 'garlic',
                'short' => 'Pungent, plump native garlic bulbs with tight papery skin.',
                'shelf_life' => '3 to 4 weeks in a cool dry basket', 'storage' => 'Keep whole bulbs in an airy basket away from moisture.',
                'origin' => 'Belagavi & Haveri farms, Karnataka', 'uses' => 'key ingredient for chutneys, rasam, curries, and tempering.',
                'unit' => 'kg', 'unit_qty' => '0.250', 'price' => 5800, 'mrp' => 7000,
                'kcal' => '149', 'protein' => '6.4', 'carbs' => '33.1', 'fibre' => '2.1',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 5800, 'mrp' => 7000],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 11200, 'mrp' => 13500],
                ],
            ],
            [
                'category' => 'herbs-and-seasonings', 'sku' => 'NF-HRB-010', 'name' => 'Holy Basil (Tulsi)', 'name_kn' => 'ತುಳಸಿ', 'slug' => 'holy-basil-tulsi',
                'short' => 'Fresh, aromatic native tulsi sprigs harvested clean each morning.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Wrap loosely in damp paper inside a breathable container.',
                'origin' => 'Mandya & Ramanagara farms, Karnataka', 'uses' => 'cherished for herbal teas, kashaya, and home remedies.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 1800, 'mrp' => 2400,
                'kcal' => '23', 'protein' => '3.2', 'carbs' => '2.7', 'fibre' => '1.6',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 1800, 'mrp' => 2400],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 3200, 'mrp' => 4400],
                ],
            ],

            // 6. Exotic Vegetables — additional (5)
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-006', 'name' => 'Cherry Tomato', 'name_kn' => 'ಚೆರ್ರಿ ಟೊಮ್ಯಾಟೊ', 'slug' => 'cherry-tomato',
                'short' => 'Sweet, bite-sized glossy red cherry tomatoes bursting with juice.',
                'shelf_life' => '4 to 5 days in the fridge', 'storage' => 'Store unwashed in a breathable punnet in the crisper.',
                'origin' => 'Chikkaballapur polyhouse farms, Karnataka', 'uses' => 'brilliant in salads, pasta, bruschetta, and snack bowls.',
                'unit' => 'pack', 'unit_qty' => '1.000', 'price' => 5500, 'mrp' => 6800,
                'kcal' => '18', 'protein' => '0.9', 'carbs' => '3.9', 'fibre' => '1.2',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'pack', 'price' => 5500, 'mrp' => 6800],
                    ['qty' => '2.000', 'unit' => 'pack', 'price' => 10400, 'mrp' => 13000],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-007', 'name' => 'Yellow Capsicum', 'name_kn' => 'ಹಳದಿ ದೊಣ್ಣ ಮೆಣಸಿನಕಾಯಿ', 'slug' => 'yellow-capsicum',
                'short' => 'Bright, crisp yellow bell peppers with mild fruity sweetness.',
                'shelf_life' => '5 to 6 days in the fridge', 'storage' => 'Keep dry inside the vegetable drawer.',
                'origin' => 'Hoskote polyhouse farms, Karnataka', 'uses' => 'ideal for stir-fries, pizzas, tikka, and rainbow salads.',
                'unit' => 'kg', 'unit_qty' => '0.500', 'price' => 8600, 'mrp' => 10200,
                'kcal' => '27', 'protein' => '1.0', 'carbs' => '6.3', 'fibre' => '0.9',
                'packages' => [
                    ['qty' => '0.250', 'unit' => 'kg', 'price' => 4500, 'mrp' => 5400],
                    ['qty' => '0.500', 'unit' => 'kg', 'price' => 8600, 'mrp' => 10200],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-008', 'name' => 'Red Cabbage', 'name_kn' => 'ಕೆಂಪು ಎಲೆಕೋಸು', 'slug' => 'red-cabbage',
                'short' => 'Crisp, deep-purple cabbage heads packed with natural anthocyanins.',
                'shelf_life' => '7 to 10 days in the fridge', 'storage' => 'Keep whole wrapped loosely in a perforated bag.',
                'origin' => 'Ooty border & Chikkaballapur farms, Karnataka', 'uses' => 'adds crunch and colour to slaws, wraps, and stir-fries.',
                'unit' => 'piece', 'unit_qty' => '1.000', 'price' => 5800, 'mrp' => 7000,
                'kcal' => '31', 'protein' => '1.4', 'carbs' => '7.4', 'fibre' => '2.1',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'piece', 'price' => 5800, 'mrp' => 7000],
                    ['qty' => '2.000', 'unit' => 'piece', 'price' => 11000, 'mrp' => 13400],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-009', 'name' => 'Celery', 'name_kn' => 'ಸೆಲರಿ', 'slug' => 'celery',
                'short' => 'Crisp, aromatic green celery bunches ideal for soups and juices.',
                'shelf_life' => '5 to 7 days in the fridge', 'storage' => 'Wrap stalks in foil or damp paper inside the crisper.',
                'origin' => 'Chikkaballapur & Kolar farms, Karnataka', 'uses' => 'wonderful in green juice, stocks, salads, and stir-fries.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 4800, 'mrp' => 6000, 'out_of_stock' => true,
                'kcal' => '14', 'protein' => '0.7', 'carbs' => '3.0', 'fibre' => '1.6',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 4800, 'mrp' => 6000],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 9000, 'mrp' => 11400],
                ],
            ],
            [
                'category' => 'exotic-vegetables', 'sku' => 'NF-EXO-010', 'name' => 'Kale', 'name_kn' => 'ಕೇಲ್ ಸೊಪ್ಪು', 'slug' => 'kale',
                'short' => 'Curly, dark-green superfood kale grown in clean polyhouse beds.',
                'shelf_life' => '3 to 4 days in the fridge', 'storage' => 'Store unwashed in a breathable pouch lined with tissue.',
                'origin' => 'Hoskote polyhouse farms, Karnataka', 'uses' => 'great for smoothies, baked kale chips, soups, and salads.',
                'unit' => 'bunch', 'unit_qty' => '1.000', 'price' => 6200, 'mrp' => 7500,
                'kcal' => '49', 'protein' => '4.3', 'carbs' => '8.8', 'fibre' => '3.6',
                'packages' => [
                    ['qty' => '1.000', 'unit' => 'bunch', 'price' => 6200, 'mrp' => 7500],
                    ['qty' => '2.000', 'unit' => 'bunch', 'price' => 11800, 'mrp' => 14400],
                ],
            ],
        ];
    }
}
