{{-- wire:ignore: home.js fills icons, product-grid, header/footer; avoid Livewire morph conflicts. --}}
<div wire:ignore>
  @include('storefrontend.partials.header')

  <section id="home" class="hero scroll-target">
    <div class="wrap hero__grid">
      <div>
        <span class="hero__kicker">Harvested at dawn • Bengaluru</span>
        <h1>Fresh. Naati. Straight to Your Home.</h1>
        <p class="hero__lead">Fresh vegetables sourced from local farmers and delivered to your doorstep.</p>
        <div class="hero__actions">
          <a class="btn-hero" href="#products">Shop Now <span data-icon="arrow-right" data-icon-class="icon-4"></span></a>
          <a class="btn-hero-ghost" href="#baskets"><span data-icon="shopping-basket" data-icon-class="icon-4"></span> Explore Weekly Baskets</a>
        </div>
      </div>
      <div class="hero__frame">
        <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="Basket of fresh vegetables" width="1024" height="1024">
        <div class="hero__caption">
          <div>
            <p class="eyebrow">Today's farm dispatch</p>
            <p>100% Traceable Harvest</p>
          </div>
          <span class="hero__rating"><span data-icon="star" data-icon-class="icon-3 icon-fill star"></span> 4.9</span>
        </div>
      </div>
    </div>
  </section>

  <main id="main">
    <div class="wrap">
      <section class="section-loose" aria-labelledby="category-heading">
        <div class="section-head">
          <div>
            <p class="eyebrow">01 / Browse by harvest</p>
            <h2 id="category-heading" class="section-title">Shop by Category</h2>
          </div>
          <p class="section-lede">Explore our daily selection of native Indian varieties, crisp leafy greens, and curated family baskets.</p>
        </div>
        <div class="category-grid">
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="All Vegetables" loading="lazy" width="512" height="512">
            <h3>All Vegetables</h3>
            <p>45+ varieties</p>
          </a>
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/spinach.jpg') }}" alt="Leafy Greens" loading="lazy" width="512" height="512">
            <h3>Leafy Greens</h3>
            <p>Picked at dawn</p>
          </a>
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/carrot.jpg') }}" alt="Root Vegetables" loading="lazy" width="512" height="512">
            <h3>Root Vegetables</h3>
            <p>Farm-cured</p>
          </a>
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/greens-beans.jpg') }}" alt="Seasonal Vegetables" loading="lazy" width="512" height="512">
            <h3>Seasonal Vegetables</h3>
            <p>Peak flavour</p>
          </a>
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/onion.jpg') }}" alt="Organic / Naati" loading="lazy" width="512" height="512">
            <h3>Organic / Naati</h3>
            <p>Desi heirloom</p>
          </a>
          <a class="category-card" href="#products">
            <img src="{{ asset('storefront/assets/images/tomato.jpg') }}" alt="Vegetable Baskets" loading="lazy" width="512" height="512">
            <h3>Vegetable Baskets</h3>
            <p>Save up to 15%</p>
          </a>
        </div>
      </section>

      <section id="products" class="section-block scroll-target" aria-labelledby="product-heading">
        <div class="section-head">
          <div>
            <p class="eyebrow">02 / Daily kitchen staples</p>
            <h2 id="product-heading" class="section-title">Popular Products</h2>
          </div>
          <div class="product-tools" role="group" aria-label="Product filters">
            <button type="button" data-filter="all" aria-pressed="true">All</button>
            <button type="button" data-filter="naati" aria-pressed="false">Naati Specials</button>
            <button type="button" data-filter="under50" aria-pressed="false">Under ₹50</button>
            <button type="button" data-filter="leafy" aria-pressed="false">Leafy</button>
          </div>
        </div>
        <div id="product-grid" class="product-grid" wire:ignore></div>
      </section>

      <section id="seasonal" class="seasonal scroll-target">
        <img class="seasonal__photo" src="{{ asset('storefront/assets/images/seasonal.jpg') }}" alt="" loading="lazy" width="1200" height="800">
        <div class="seasonal__copy">
          <span class="seasonal__badge">Seasonal Harvest</span>
          <h2 class="section-title">Seasonal Vegetables at Peak Nutrition</h2>
          <p>Enjoy naturally ripened seasonal favourites—from tender avarekalu to sweet winter carrots—grown without artificial ripening.</p>
          <a class="btn-on-photo" href="#products">Explore Seasonal <span data-icon="arrow-right" data-icon-class="icon-4"></span></a>
        </div>
      </section>

      <section id="baskets" class="section-block scroll-target" aria-labelledby="basket-heading">
        <div class="section-head">
          <div>
            <p class="eyebrow">04 / Curated subscriptions</p>
            <h2 id="basket-heading" class="section-title">Weekly Vegetable Baskets</h2>
          </div>
          <p class="section-lede">Pre-packed weekly assortments tailored for Indian home cooking. Save up to 15% on every basket.</p>
        </div>
        <div class="basket-grid">
          <article class="basket-card">
            <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="Family Naati Basket" loading="lazy" width="800" height="450">
            <span class="basket-card__badge">Most Popular • 6 kg</span>
            <h3>Family Naati Basket</h3>
            <p>12+ daily essentials including tomatoes, onions, potatoes, carrots, beans, and 3 leafy green bunches.</p>
            <div class="basket-card__buy">
              <p><b>₹399</b> <s>₹470</s></p>
              <button type="button" data-basket="Family Naati Basket">Add Basket</button>
            </div>
          </article>
          <article class="basket-card">
            <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="Couple's Greens Basket" loading="lazy" width="800" height="450">
            <span class="basket-card__badge">For 2–3 Members • 3.5 kg</span>
            <h3>Couple's Greens Basket</h3>
            <p>Balanced mix of salad cucumbers, cherry-sized naati tomatoes, okra, and fresh morning greens.</p>
            <div class="basket-card__buy">
              <p><b>₹249</b> <s>₹290</s></p>
              <button type="button" data-basket="Couple's Greens Basket">Add Basket</button>
            </div>
          </article>
          <article class="basket-card">
            <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="Naati Wellness Basket" loading="lazy" width="800" height="450">
            <span class="basket-card__badge">Immunity &amp; Roots • 4 kg</span>
            <h3>Naati Wellness Basket</h3>
            <p>Nutrient-dense drumsticks, Ooty carrots, beetroot, spinach, and traditional desi herbs.</p>
            <div class="basket-card__buy">
              <p><b>₹319</b> <s>₹375</s></p>
              <button type="button" data-basket="Naati Wellness Basket">Add Basket</button>
            </div>
          </article>
        </div>
      </section>
    </div>
  </main>

  <section id="reasons" class="reasons" aria-labelledby="reasons-heading">
    <div class="wrap">
      <p class="eyebrow">05 / Our promise</p>
      <h2 id="reasons-heading" class="section-title">Why Choose Naati Basket?</h2>
      <div class="reason-grid">
        <div class="reason">
          <span class="reason__icon"><span data-icon="sprout" data-icon-class="icon-5"></span></span>
          <h3>Directly Sourced from Local Farmers</h3>
          <p>Zero middlemen. Fair prices for Karnataka farmers and fresher harvests for your kitchen.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="leaf" data-icon-class="icon-5"></span></span>
          <h3>Fresh &amp; Carefully Selected Produce</h3>
          <p>Every batch is hand-sorted at dawn for colour, firmness, and natural aroma before dispatch.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="wheat" data-icon-class="icon-5"></span></span>
          <h3>Traditional Naati / Desi Varieties</h3>
          <p>Authentic heirloom seeds with rich taste—from tangy naati tomatoes to aromatic coriander.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="truck" data-icon-class="icon-5"></span></span>
          <h3>Convenient Home Delivery</h3>
          <p>Morning doorstep delivery in eco-friendly packaging so you never miss a fresh meal.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="reviews" class="reviews" aria-labelledby="reviews-heading">
    <div class="wrap">
      <p class="eyebrow">06 / Community love</p>
      <h2 id="reviews-heading" class="section-title">Trusted by Bengaluru Kitchens</h2>
      <div class="review-grid">
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"The naati tomatoes and spinach taste just like what we used to get in my hometown. Everything arrives crisp by 7:30 AM."</blockquote>
          <figcaption>
            <span class="review__avatar">AK</span>
            <span><b>Ananya Kulkarni</b><span>Indiranagar, Bengaluru</span></span>
          </figcaption>
        </figure>
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"The Family Naati Basket has simplified our weekly grocery shopping. Zero plastic clutter and genuinely farm-fresh produce."</blockquote>
          <figcaption>
            <span class="review__avatar">RN</span>
            <span><b>Raghavendra Nair</b><span>Jayanagar, Bengaluru</span></span>
          </figcaption>
        </figure>
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"Finally found tender drumsticks and desi brinjals that cook evenly and taste authentic. Highly recommend!"</blockquote>
          <figcaption>
            <span class="review__avatar">SM</span>
            <span><b>Shruthi Menon</b><span>Whitefield, Bengaluru</span></span>
          </figcaption>
        </figure>
      </div>
    </div>
  </section>

  @include('storefrontend.partials.footer')
  
</div>
