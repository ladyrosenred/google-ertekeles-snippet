<?php
/**
 * Plugin Name: BR Review Carousel
 * Description: Google-szerű vélemény carousel shortcode, állítható színekkel, csillagokkal és kattintható buborékkal.
 * Version: 1.0.0
 * Author: Web in-Spiration
 */

if (!defined('ABSPATH')) exit;

final class BR_Review_Carousel {
    private const OPTION_KEY = 'br_rc_settings';
    private static $assets_enqueued = false;

    public static function init() {
        add_shortcode('br_review_carousel', [__CLASS__, 'render_shortcode']);
        add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
    }

    private static function default_settings() {
        return [
            'title' => 'Vélemények rólunk',
            'subtitle' => 'Vásárlóink visszajelzései a Google-on',
            'top_stars' => 3,
            'desktop' => 3,
            'tablet' => 2,
            'autoplay' => 1,
            'interval' => 4500,
            'bg' => '#f2f2f2',
            'card_bg' => '#f8eded',
            'card_border' => '#e8dddd',
            'text_color' => '#23252b',
            'muted_color' => '#8a8f99',
            'star_color' => '#d4a514',
            'button_bg' => '#3fc1d3',
            'button_text' => '#ffffff',
            'bubble_bg' => '#8fb4cb',
            'more_text' => 'Még több vélemény',
            'more_url' => '',
            'items' => [
                ['name' => 'Kovács Anna', 'role' => 'Helyi idegenvezető', 'text' => 'Csodás, minőségi termékek! Nagyon hálás vagyok érte!', 'stars' => 5, 'link' => ''],
                ['name' => 'Nagy Péter', 'role' => 'Vásárló', 'text' => 'Gyors szállítás és gyönyörű csomagolás.', 'stars' => 5, 'link' => ''],
                ['name' => 'Szabó Júlia', 'role' => 'Hobbipék', 'text' => 'Tökéletesen illeszkednek az életmódomba.', 'stars' => 5, 'link' => ''],
            ],
        ];
    }

    private static function get_settings() {
        $saved = get_option(self::OPTION_KEY, []);
        $defaults = self::default_settings();

        if (!is_array($saved)) {
            return $defaults;
        }

        $settings = wp_parse_args($saved, $defaults);
        if (empty($settings['items']) || !is_array($settings['items'])) {
            $settings['items'] = $defaults['items'];
        }

        return $settings;
    }

    public static function add_admin_menu() {
        add_options_page(
            'BR Review Carousel',
            'BR Review Carousel',
            'manage_options',
            'br-review-carousel',
            [__CLASS__, 'render_admin_page']
        );
    }

    public static function register_settings() {
        register_setting('br_rc_settings_group', self::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
            'default' => self::default_settings(),
        ]);
    }

    public static function sanitize_settings($input) {
        $defaults = self::default_settings();
        if (!is_array($input)) {
            return $defaults;
        }

        $clean = $defaults;

        $clean['title'] = sanitize_text_field($input['title'] ?? $defaults['title']);
        $clean['subtitle'] = sanitize_text_field($input['subtitle'] ?? $defaults['subtitle']);
        $clean['top_stars'] = max(1, min(5, (int)($input['top_stars'] ?? $defaults['top_stars'])));
        $clean['desktop'] = max(1, min(4, (int)($input['desktop'] ?? $defaults['desktop'])));
        $clean['tablet'] = max(1, min(3, (int)($input['tablet'] ?? $defaults['tablet'])));
        $clean['autoplay'] = empty($input['autoplay']) ? 0 : 1;
        $clean['interval'] = max(1000, (int)($input['interval'] ?? $defaults['interval']));

        $color_fields = ['bg', 'card_bg', 'card_border', 'text_color', 'muted_color', 'star_color', 'button_bg', 'button_text', 'bubble_bg'];
        foreach ($color_fields as $field) {
            $candidate = sanitize_hex_color($input[$field] ?? '');
            $clean[$field] = $candidate ? $candidate : $defaults[$field];
        }

        $clean['more_text'] = sanitize_text_field($input['more_text'] ?? $defaults['more_text']);
        $clean['more_url'] = esc_url_raw($input['more_url'] ?? '');

        $names = isset($input['item_name']) && is_array($input['item_name']) ? $input['item_name'] : [];
        $roles = isset($input['item_role']) && is_array($input['item_role']) ? $input['item_role'] : [];
        $texts = isset($input['item_text']) && is_array($input['item_text']) ? $input['item_text'] : [];
        $stars = isset($input['item_stars']) && is_array($input['item_stars']) ? $input['item_stars'] : [];
        $links = isset($input['item_link']) && is_array($input['item_link']) ? $input['item_link'] : [];

        $clean['items'] = [];
        $count = max(count($names), count($roles), count($texts), count($stars), count($links));
        for ($i = 0; $i < $count; $i++) {
            $name = sanitize_text_field($names[$i] ?? '');
            $role = sanitize_text_field($roles[$i] ?? '');
            $text = sanitize_textarea_field($texts[$i] ?? '');
            $item_stars = max(1, min(5, (int)($stars[$i] ?? 5)));
            $link = esc_url_raw($links[$i] ?? '');

            if ($name === '' && $role === '' && $text === '') {
                continue;
            }

            $clean['items'][] = [
                'name' => $name,
                'role' => $role,
                'text' => $text,
                'stars' => $item_stars,
                'link' => $link,
            ];
        }

        if (empty($clean['items'])) {
            $clean['items'] = $defaults['items'];
        }

        return $clean;
    }

    public static function render_admin_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = self::get_settings();
        ?>
        <div class="wrap">
            <h1>BR Review Carousel</h1>
            <p><strong>Shortcode:</strong> <code>[br_review_carousel]</code></p>
            <form method="post" action="options.php">
                <?php settings_fields('br_rc_settings_group'); ?>

                <h2>Fejléc és működés</h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="br-title">Cím</label></th>
                        <td><input id="br-title" type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[title]" value="<?php echo esc_attr($settings['title']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="br-subtitle">Alcím</label></th>
                        <td><input id="br-subtitle" type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[subtitle]" value="<?php echo esc_attr($settings['subtitle']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="br-top-stars">Felső csillagok száma</label></th>
                        <td><input id="br-top-stars" type="number" min="1" max="5" name="<?php echo esc_attr(self::OPTION_KEY); ?>[top_stars]" value="<?php echo (int)$settings['top_stars']; ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row">Carousel</th>
                        <td>
                            Desktop: <input type="number" min="1" max="4" name="<?php echo esc_attr(self::OPTION_KEY); ?>[desktop]" value="<?php echo (int)$settings['desktop']; ?>">
                            &nbsp; Tablet: <input type="number" min="1" max="3" name="<?php echo esc_attr(self::OPTION_KEY); ?>[tablet]" value="<?php echo (int)$settings['tablet']; ?>">
                            &nbsp; Interval (ms): <input type="number" min="1000" step="100" name="<?php echo esc_attr(self::OPTION_KEY); ?>[interval]" value="<?php echo (int)$settings['interval']; ?>">
                            <label style="margin-left:12px;"><input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[autoplay]" value="1" <?php checked((int)$settings['autoplay'], 1); ?>> Autoplay</label>
                        </td>
                    </tr>
                </table>

                <h2>Színek</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $color_labels = [
                        'bg' => 'Háttér',
                        'card_bg' => 'Kártya háttér',
                        'card_border' => 'Kártya keret',
                        'text_color' => 'Szöveg',
                        'muted_color' => 'Másodlagos szöveg',
                        'star_color' => 'Csillag',
                        'button_bg' => 'Gomb háttér',
                        'button_text' => 'Gomb szöveg',
                        'bubble_bg' => 'Buborék szín',
                    ];
                    foreach ($color_labels as $field => $label):
                    ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($label); ?></th>
                        <td><input type="color" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($field); ?>]" value="<?php echo esc_attr($settings[$field]); ?>"></td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <h2>További gomb</h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="br-more-text">Gomb felirat</label></th>
                        <td><input id="br-more-text" type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[more_text]" value="<?php echo esc_attr($settings['more_text']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="br-more-url">Gomb link</label></th>
                        <td><input id="br-more-url" type="url" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[more_url]" value="<?php echo esc_attr($settings['more_url']); ?>"></td>
                    </tr>
                </table>

                <h2>Vélemények</h2>
                <table class="widefat" id="br-rc-items-table">
                    <thead>
                        <tr>
                            <th>Név</th>
                            <th>Szerep</th>
                            <th>Vélemény</th>
                            <th>Csillag (1-5)</th>
                            <th>Buborék link</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="br-rc-items-body">
                        <?php foreach ($settings['items'] as $item): ?>
                            <tr>
                                <td><input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_name][]" value="<?php echo esc_attr($item['name']); ?>"></td>
                                <td><input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_role][]" value="<?php echo esc_attr($item['role']); ?>"></td>
                                <td><textarea rows="3" class="large-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_text][]"><?php echo esc_textarea($item['text']); ?></textarea></td>
                                <td><input type="number" min="1" max="5" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_stars][]" value="<?php echo (int)$item['stars']; ?>"></td>
                                <td><input type="url" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_link][]" value="<?php echo esc_attr($item['link']); ?>"></td>
                                <td><button type="button" class="button br-rc-remove-row">Törlés</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button button-secondary" id="br-rc-add-row">+ Vélemény hozzáadása</button></p>

                <?php submit_button('Mentés'); ?>
            </form>
        </div>

        <script>
        (function(){
            var tableBody = document.getElementById('br-rc-items-body');
            var addBtn = document.getElementById('br-rc-add-row');
            if (!tableBody || !addBtn) return;

            function removeRow(btn){
                var row = btn.closest('tr');
                if (!row) return;
                row.remove();
            }

            addBtn.addEventListener('click', function(){
                var row = document.createElement('tr');
                row.innerHTML = '' +
                    '<td><input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_name][]" value=""></td>' +
                    '<td><input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_role][]" value=""></td>' +
                    '<td><textarea rows="3" class="large-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_text][]"></textarea></td>' +
                    '<td><input type="number" min="1" max="5" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_stars][]" value="5"></td>' +
                    '<td><input type="url" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[item_link][]" value=""></td>' +
                    '<td><button type="button" class="button br-rc-remove-row">Törlés</button></td>';
                tableBody.appendChild(row);
            });

            tableBody.addEventListener('click', function(e){
                if (e.target && e.target.classList.contains('br-rc-remove-row')) {
                    removeRow(e.target);
                }
            });
        })();
        </script>
        <?php
    }

    private static function enqueue_assets() {
        if (self::$assets_enqueued) return;

        wp_enqueue_style('br-review-carousel-style', plugin_dir_url(__FILE__) . 'style.css', [], '1.0.0');

        wp_register_script('br-review-carousel-script', false, [], '1.0.0', true);
        wp_enqueue_script('br-review-carousel-script');

        $js = <<<JS
(function(){
  function perView(el){
    var d = parseInt(el.getAttribute('data-desktop') || '3', 10);
    var t = parseInt(el.getAttribute('data-tablet') || '2', 10);
    if (window.innerWidth <= 767) return 1;
    if (window.innerWidth <= 1023) return t;
    return d;
  }

  function initCarousel(root){
    var viewport = root.querySelector('.br-rc-viewport');
    var track = root.querySelector('.br-rc-track');
    var originalCards = Array.prototype.slice.call(root.querySelectorAll('.br-rc-card'));
    var controlsWrap = root.querySelector('.br-rc-controls');
    if (!track || !originalCards.length) return;

    var cards = originalCards;
    var index = 0, cardW = 0, maxIndex = 0, timer = null, dots = [];
    var auto = root.getAttribute('data-autoplay') === '1';
    var interval = parseInt(root.getAttribute('data-interval') || '4500', 10);
    var isTransitioning = false;

    function cloneCards(){
      var pv = perView(root);
      var clonesBefore = [];
      var clonesAfter = [];
      
      for (var i = 0; i < pv; i++){
        var cloneBefore = originalCards[originalCards.length - 1 - i].cloneNode(true);
        cloneBefore.classList.add('br-rc-clone');
        clonesBefore.unshift(cloneBefore);
        
        var cloneAfter = originalCards[i].cloneNode(true);
        cloneAfter.classList.add('br-rc-clone');
        clonesAfter.push(cloneAfter);
      }
      
      clonesBefore.forEach(function(c){ track.insertBefore(c, track.firstChild); });
      clonesAfter.forEach(function(c){ track.appendChild(c); });
      
      cards = Array.prototype.slice.call(track.querySelectorAll('.br-rc-card'));
      index = pv;
    }

    function createDots(){
      if (!controlsWrap) return;
      controlsWrap.innerHTML = '';
      dots = [];
      for (var i = 0; i < originalCards.length; i++){
        var dot = document.createElement('span');
        dot.className = 'br-rc-dot';
        dot.setAttribute('data-index', i);
        if (i === 0) dot.classList.add('active');
        controlsWrap.appendChild(dot);
        dots.push(dot);
        
        (function(idx){
          dot.addEventListener('click', function(){
            var pv = perView(root);
            index = idx + pv;
            update(true);
            updateDots();
            stopAuto();
            startAuto();
          });
        })(i);
      }
    }

    function updateDots(){
      var pv = perView(root);
      var realIndex = index - pv;
      if (realIndex < 0) realIndex = originalCards.length + realIndex;
      if (realIndex >= originalCards.length) realIndex = realIndex % originalCards.length;
      
      dots.forEach(function(dot, i){
        if (i === realIndex) {
          dot.classList.add('active');
        } else {
          dot.classList.remove('active');
        }
      });
    }

    function layout(){
      var pv = perView(root);
      
      var existingClones = track.querySelectorAll('.br-rc-clone');
      existingClones.forEach(function(c){ c.remove(); });
      
      cloneCards();
      
      cards.forEach(function(c){ 
        c.style.width = 'calc(' + (100 / pv) + '% - 32px)';
        c.style.flexShrink = '0';
      });
      
      cardW = 100 / pv;
      
      maxIndex = cards.length - pv;
      createDots();
      update(false);
    }

    function update(animate){
      if (animate === false) {
        track.style.transition = 'none';
      } else {
        track.style.transition = 'transform 0.3s ease';
      }
      track.style.transform = 'translateX(-' + (index * cardW) + '%)';
      updateDots();
      
      if (animate === false) {
        setTimeout(function(){ track.style.transition = 'transform 0.3s ease'; }, 50);
      }
    }

    function go(delta){
      if (isTransitioning) return;
      isTransitioning = true;
      
      index += delta;
      update(true);
      
      setTimeout(function(){
        var pv = perView(root);
        if (index >= cards.length - pv) {
          index = pv;
          update(false);
        } else if (index < pv) {
          index = cards.length - pv - pv;
          update(false);
        }
        isTransitioning = false;
      }, 300);
    }

    function startAuto(){
      if (!auto) return;
      stopAuto();
      timer = setInterval(function(){ go(1); }, Math.max(1000, interval));
    }

    function stopAuto(){
      if (timer) clearInterval(timer);
      timer = null;
    }

    root.addEventListener('mouseenter', stopAuto);
    root.addEventListener('mouseleave', startAuto);
    root.addEventListener('touchstart', stopAuto);
    root.addEventListener('touchend', startAuto);
    window.addEventListener('resize', layout);

    layout();
    startAuto();
  }

  document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.br-rc-wrap').forEach(initCarousel);
  });
})();
JS;
        wp_add_inline_script('br-review-carousel-script', $js);
        self::$assets_enqueued = true;
    }

    public static function render_shortcode($atts) {
        self::enqueue_assets();

        $settings = self::get_settings();

        $atts = shortcode_atts([
            'title' => (string)$settings['title'],
            'subtitle' => (string)$settings['subtitle'],
            'top_stars' => (string)$settings['top_stars'],
            'desktop' => (string)$settings['desktop'],
            'tablet' => (string)$settings['tablet'],
            'autoplay' => (string)$settings['autoplay'],
            'interval' => (string)$settings['interval'],
            'bg' => (string)$settings['bg'],
            'card_bg' => (string)$settings['card_bg'],
            'card_border' => (string)$settings['card_border'],
            'text_color' => (string)$settings['text_color'],
            'muted_color' => (string)$settings['muted_color'],
            'star_color' => (string)$settings['star_color'],
            'button_bg' => (string)$settings['button_bg'],
            'button_text' => (string)$settings['button_text'],
            'bubble_bg' => (string)$settings['bubble_bg'],
            'more_text' => (string)$settings['more_text'],
            'more_url' => (string)$settings['more_url'],
            'items' => '',
        ], $atts, 'br_review_carousel');

        $items = $settings['items'];
        if (!empty($atts['items'])) {
            $decoded = json_decode(html_entity_decode($atts['items']), true);
            if (is_array($decoded) && !empty($decoded)) $items = $decoded;
        }

        $uid = 'br-rc-' . wp_rand(1000, 999999);
        $style = sprintf(
            '--br-bg:%s;--br-card-bg:%s;--br-card-border:%s;--br-text:%s;--br-muted:%s;--br-star:%s;--br-button-bg:%s;--br-button-text:%s;--br-bubble-bg:%s;',
            esc_attr($atts['bg']),
            esc_attr($atts['card_bg']),
            esc_attr($atts['card_border']),
            esc_attr($atts['text_color']),
            esc_attr($atts['muted_color']),
            esc_attr($atts['star_color']),
            esc_attr($atts['button_bg']),
            esc_attr($atts['button_text']),
            esc_attr($atts['bubble_bg'])
        );

        ob_start(); ?>
        <section id="<?php echo esc_attr($uid); ?>" class="br-rc-wrap"
            style="<?php echo esc_attr($style); ?>"
            data-desktop="<?php echo (int)$atts['desktop']; ?>"
            data-tablet="<?php echo (int)$atts['tablet']; ?>"
            data-autoplay="<?php echo $atts['autoplay'] === '1' ? '1' : '0'; ?>"
            data-interval="<?php echo (int)$atts['interval']; ?>">

            <div class="br-rc-inner">
                <?php if (!empty($atts['title']) || !empty($atts['subtitle']) || !empty($atts['top_stars'])): ?>
                <div class="br-rc-head">
                    <?php if (!empty($atts['title'])): ?>
                        <h2 class="br-rc-title"><?php echo esc_html($atts['title']); ?></h2>
                    <?php endif; ?>
                    
                    <?php if (!empty($atts['top_stars']) && (int)$atts['top_stars'] > 0): ?>
                    <div class="br-rc-stars-top">
                        <?php 
                        $top_stars = max(1, min(5, (int)$atts['top_stars']));
                        for ($i = 0; $i < $top_stars; $i++) {
                            echo '<span>★</span>';
                        }
                        ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($atts['subtitle'])): ?>
                        <p class="br-rc-sub"><?php echo esc_html($atts['subtitle']); ?></p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="br-rc-viewport">
                    <div class="br-rc-track">
                        <?php foreach ($items as $item):
                            $name = isset($item['name']) ? $item['name'] : '';
                            $role = isset($item['role']) ? $item['role'] : '';
                            $text = isset($item['text']) ? $item['text'] : '';
                            $stars = isset($item['stars']) ? (int)$item['stars'] : 5;
                            $stars = max(1, min(5, $stars));
                        ?>
                            <article class="br-rc-card">
                                <div class="br-rc-card-stars"><?php echo str_repeat('★', $stars); ?></div>
                                <div class="br-rc-card-text">"<?php echo esc_html($text); ?>"</div>
                                <div class="br-rc-sep"></div>
                                <p class="br-rc-name"><?php echo esc_html($name); ?></p>
                                <p class="br-rc-role"><?php echo esc_html($role); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="br-rc-controls"></div>

                <?php if (!empty($atts['more_url'])): ?>
                    <div class="br-rc-more-wrap">
                        <a class="br-rc-more" href="<?php echo esc_url($atts['more_url']); ?>" target="_blank" rel="noopener nofollow">
                            <?php echo esc_html($atts['more_text']); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }
}
BR_Review_Carousel::init();