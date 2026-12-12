# NaatiBasket — Stage 2: Convert Storefront to Livewire + Blade

## Authorization

I authorize converting all 15 imported customer storefront pages into Laravel Livewire components with Blade views.

The project already uses Laravel 13 and Livewire 4.

**Component namespace:** `App\Livewire\Storefront`

**Blade view directory:** `resources/views/storefrontend/`

This stage is limited to component and view creation. Do not implement backend business logic or integrate the storefront with existing admin functionality.

## 1. Protect existing project state

Before starting:

- Check the current branch, commit SHA and Git working-tree status.
- Preserve the existing uncommitted `docs/agent.md` modification.
- Preserve the previously imported `resources/storefront/` and `public/storefront/` files.
- Do not reset, stash, discard or commit existing changes.
- Inspect whether any target component or view files already exist.
- Never overwrite existing files without inspecting and reporting conflicts.

## 2. Create 15 Livewire components

Create these components under `app/Livewire/Storefront/`:

| Component | Original page |
|---|---|
| Home.php | index.php |
| Product.php | product.php |
| Cart.php | cart.php |
| Checkout.php | checkout.php |
| OrderConfirmation.php | order-confirmation.php |
| Wishlist.php | wishlist.php |
| Address.php | address.php |
| Profile.php | profile.php |
| Orders.php | orders.php |
| Wallet.php | wallet.php |
| Referral.php | referral.php |
| Login.php | login.php |
| Register.php | register.php |
| NotFound.php | 404.php |
| ErrorPage.php | error.php |

Use proper Livewire 4 component conventions and namespaces.

Each component must render its corresponding Blade view. Avoid putting large HTML templates inside PHP component classes.

## 3. Create Blade views

Create all page templates under:

`resources/views/storefrontend/pages/`

Required files:

- `home.blade.php`
- `product.blade.php`
- `cart.blade.php`
- `checkout.blade.php`
- `order-confirmation.blade.php`
- `wishlist.blade.php`
- `address.blade.php`
- `profile.blade.php`
- `orders.blade.php`
- `wallet.blade.php`
- `referral.blade.php`
- `login.blade.php`
- `register.blade.php`
- `404.blade.php`
- `error.blade.php`

Convert the original HTML into valid Blade syntax.

Preserve:
- Original visual design and styling.
- All page sections and content.
- Responsive behaviour.
- Existing CSS class names and HTML structure wherever possible.
- Existing image references and frontend assets.
- Product and order query-string handling.
- Referral query-string handling.

Do not simplify or redesign the frontend.

## 4. Shared storefront layout

Create a separate storefront layout:

`resources/views/storefrontend/layouts/app.blade.php`

If appropriate, create:

`resources/views/storefrontend/partials/header.blade.php`

`resources/views/storefrontend/partials/footer.blade.php`

Use Blade layout sections or the appropriate Livewire layout mechanism.

Ensure every storefront page uses the storefront layout consistently.

Do not use or modify:
- `resources/views/layouts/admin.blade.php`
- Existing guest/authentication layouts
- Existing admin components

## 5. Existing CSS, JavaScript and image assets

Use the already imported assets:

- `resources/storefront/css/`
- `resources/storefront/js/`
- `public/storefront/assets/`

Important requirements:

- Do not rename, delete or rewrite imported asset files.
- Do not modify admin CSS or JavaScript.
- Keep storefront CSS isolated from the admin.
- Preserve JavaScript ES module imports.
- Verify all relative image paths.
- Do not assume files inside `resources/` are directly accessible to browsers.
- Identify the correct asset-loading strategy for the existing Laravel setup.

Do not modify Vite configuration, `resources/css/app.css` or `resources/js/app.js` without separate approval.

If a separate Vite entry or asset-copy operation is necessary, report the requirement instead of making unauthorized changes.

## 6. Preserve existing frontend demo behaviour

The original frontend uses JavaScript modules and browser storage.

Preserve the existing demo behaviour for:

- Cart
- Wishlist
- Checkout
- Addresses
- Customer profile
- Orders
- Wallet
- Referral

Do not replace existing demo behaviour with new implementations.

Do not move existing JavaScript interactions into Livewire actions merely to make the pages appear more integrated.

Livewire components may initially act as page-level rendering components. Add Livewire state and actions only where necessary for the existing page to render correctly without changing its demo behaviour.

### Livewire and JavaScript compatibility

Pay particular attention to Livewire DOM morphing.

- Avoid having Livewire and JavaScript independently manipulate the same DOM elements.
- Use `wire:ignore` only where necessary and document why.
- Do not initialize page scripts repeatedly after every Livewire update.
- Preserve event listeners and module initialization.
- Do not introduce duplicate event handlers.
- Avoid global JavaScript namespace pollution.

## 7. Strict exclusions

This authorization does not include:

- Adding or modifying Laravel routes.
- Changing the `/` welcome route.
- Changing existing `/admin/*` or `/agronomist/*` routes.
- Modifying Fortify authentication or login redirects.
- Implementing customer authentication.
- Creating controllers.
- Creating database tables, migrations or seeders.
- Connecting storefront pages to production database records.
- Implementing cart persistence or order creation.
- Implementing payment processing.
- Implementing wallet, cashback, coupon or referral backend logic.
- Modifying Phase 10 functionality.
- Starting Phase 11 implementation.
- Installing or updating dependencies.
- Modifying admin layouts, views, styles or scripts.
- Modifying the original supplied frontend package.

**Do not add routes in this stage.** Route integration will be separately authorized after the component conversion is reviewed.

## 8. Verification

After conversion:

1. Confirm all 15 Livewire component classes exist.
2. Confirm all 15 corresponding Blade views exist.
3. Confirm component namespaces and view references are correct.
4. Confirm the shared storefront layout is valid.
5. Run PHP syntax checks on all new component classes.
6. Run appropriate Laravel/Livewire view validation.
7. Verify asset references and JavaScript module paths.
8. Inspect all Blade directives for syntax errors.
9. Check that original page content and design have been preserved.
10. Inspect `git diff` and `git status`.
11. Confirm existing admin, authentication, routes, database and Vite files remain unchanged.
12. Preserve the existing `docs/agent.md` modification.

Do not claim the storefront is runnable through Laravel URLs because routes have not yet been authorized.

## 9. Final report

Provide:

- All 15 Livewire components created.
- All 15 Blade views created.
- Shared layouts and partials created.
- Asset-loading approach and any outstanding requirements.
- JavaScript/Livewire compatibility findings.
- PHP and Blade verification results.
- Any missing or unresolved frontend functionality.
- Git status before and after.
- Exact list of changed and created files.
- Confirmation that existing admin, auth, database, routes and Phase 10/11 functionality were not modified.

**Stop after conversion and verification. Wait for separate approval before adding routes or integrating backend functionality.**