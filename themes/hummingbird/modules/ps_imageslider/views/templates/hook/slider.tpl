{**
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *}

{if $homeslider.slides}
  <section class="ps-imageslider">
    <div
      id="ps_imageslider"
      class="carousel slide"
      {if $homeslider.speed > 0}data-bs-ride="carousel"{/if}
      {if $homeslider.pause !== "hover"}data-bs-pause="false"{/if}
      {if $homeslider.wrap === "false"}data-bs-wrap="false"{/if}
    >
      <div class="carousel-inner" role="list" aria-label="{l s='Carousel container' d='Shop.Theme.Global'}">
        {foreach from=$homeslider.slides item=slide name='homeslider'}
          <div class="carousel-item{if $slide@first} active{/if}" role="listitem"{if $homeslider.speed > 0} data-bs-interval="{$homeslider.speed}"{/if}>
              <figure class="ps-imageslider__figure">
                <img src="{$slide.image_url}" alt="{$slide.legend|escape}" {if $slide@first}fetchpriority="high"{else}loading="lazy"{/if} width="{$slide.sizes[0]}" height="{$slide.sizes[1]}">
              </figure>
          </div>
        {/foreach}
      </div>
    </div>
  </section>
{/if}
