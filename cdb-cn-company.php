<?php
/**
 * Plugin Name: CDB CN Company (Unified Social Credit Code Slug)
 * Description: Company CPT meta fields for Chinese company profiles and auto slug/permalink sync from Unified Social Credit Code (统一社会信用代码).
 * Version: 1.0.0
 * Author: CDB / 常州萌联信息服务有限公司
 */

if (!defined('ABSPATH')) exit;

class CDB_CN_Company_Plugin {
	const POST_TYPE = 'company';
	const META_UCC  = '_cdb_cn_unified_social_credit_code';

	/** Meta fields based on PDF工商信息 */
	private static function fields() {
		// key => [label, type]
		return [
			'_cdb_cn_company_name'                => ['企业名称', 'text'],
			self::META_UCC                        => ['统一社会信用代码', 'text'],
			'_cdb_cn_legal_representative'         => ['法定代表人', 'text'],
			'_cdb_cn_registration_status'          => ['登记状态', 'text'],
			'_cdb_cn_founding_date'                => ['成立日期', 'date'],
			'_cdb_cn_registered_capital'           => ['注册资本', 'text'],
			'_cdb_cn_paid_in_capital'              => ['实缴资本', 'text'],
			'_cdb_cn_business_reg_no'              => ['工商注册号', 'text'],
			'_cdb_cn_taxpayer_id'                  => ['纳税人识别号', 'text'],
			'_cdb_cn_org_code'                     => ['组织机构代码', 'text'],
			'_cdb_cn_company_type'                 => ['企业类型', 'text'],
			'_cdb_cn_industry'                     => ['国标行业', 'text'],
			'_cdb_cn_english_name'                 => ['英文名', 'text'],
			'_cdb_cn_scale'                        => ['人员规模', 'text'],
			'_cdb_cn_insured_count'                => ['参保人数', 'text'],
			'_cdb_cn_region'                       => ['所属地区', 'text'],
			'_cdb_cn_reg_authority'                => ['登记机关', 'text'],
			'_cdb_cn_registered_address'           => ['注册地址', 'textarea'],
			'_cdb_cn_business_scope'               => ['经营范围', 'textarea'],
		];
	}

	public static function init() {
		add_action('init', [__CLASS__, 'register_post_type_safe'], 5);
		add_action('add_meta_boxes', [__CLASS__, 'add_meta_boxes']);
		add_action('save_post_' . self::POST_TYPE, [__CLASS__, 'save_meta'], 10, 3);

		// Permalink/slug from Unified Social Credit Code
		add_filter('wp_insert_post_data', [__CLASS__, 'sync_slug_from_ucc_pre_insert'], 10, 2);
		add_filter('post_type_link', [__CLASS__, 'post_type_link_filter'], 10, 2);

		// Admin list columns
		add_filter('manage_' . self::POST_TYPE . '_posts_columns', [__CLASS__, 'columns']);
		add_action('manage_' . self::POST_TYPE . '_posts_custom_column', [__CLASS__, 'columns_render'], 10, 2);

		register_activation_hook(__FILE__, [__CLASS__, 'on_activate']);
		register_deactivation_hook(__FILE__, [__CLASS__, 'on_deactivate']);
	}

	/**
	 * You already use post_type=company.
	 * This registers it only if it doesn't exist, so it won't break existing setup.
	 */
	public static function register_post_type_safe() {
		if (post_type_exists(self::POST_TYPE)) {
			// Ensure rewrite is reasonable (optional)
			return;
		}

		register_post_type(self::POST_TYPE, [
			'label' => '企业',
			'public' => true,
			'show_in_rest' => true,
			'has_archive' => true,
			'menu_position' => 20,
			'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'],
			'rewrite' => [
				'slug' => 'company',
				'with_front' => false,
			],
		]);
	}

	public static function on_activate() {
		self::register_post_type_safe();
		flush_rewrite_rules();
	}
	public static function on_deactivate() {
		flush_rewrite_rules();
	}

	public static function add_meta_boxes() {
		add_meta_box(
			'cdb_cn_company_profile',
			'企业信息（工商信息）',
			[__CLASS__, 'render_metabox'],
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_metabox($post) {
		wp_nonce_field('cdb_cn_company_save', 'cdb_cn_company_nonce');

		$fields = self::fields();
		echo '<style>
			.cdbcn-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
			.cdbcn-field{background:#fff;border:1px solid #e5e5e5;padding:10px;border-radius:6px;}
			.cdbcn-field label{display:block;font-weight:600;margin-bottom:6px;}
			.cdbcn-field input[type=text], .cdbcn-field input[type=date], .cdbcn-field textarea{
				width:100%;
			}
			.cdbcn-help{color:#666;margin-top:6px;font-size:12px;}
			.cdbcn-full{grid-column:1 / -1;}
		</style>';

		echo '<div class="cdbcn-grid">';

		foreach ($fields as $key => [$label, $type]) {
			$val = get_post_meta($post->ID, $key, true);
			$is_full = in_array($type, ['textarea'], true);

			echo '<div class="cdbcn-field ' . ($is_full ? 'cdbcn-full' : '') . '">';
			echo '<label for="' . esc_attr($key) . '">' . esc_html($label) . '</label>';

			if ($type === 'textarea') {
				echo '<textarea rows="4" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '">' . esc_textarea($val) . '</textarea>';
			} elseif ($type === 'date') {
				echo '<input type="date" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($val) . '">';
			} else {
				echo '<input type="text" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($val) . '">';
			}

			if ($key === self::META_UCC) {
				echo '<div class="cdbcn-help">※ 统一社会信用代码 を保存すると、この企業ページのURLスラッグが自動的にこのコードに同期されます（例: /company/9132...）。</div>';
			}
			echo '</div>';
		}

		echo '</div>';
	}

	public static function save_meta($post_id, $post, $update) {
		if (!isset($_POST['cdb_cn_company_nonce']) || !wp_verify_nonce($_POST['cdb_cn_company_nonce'], 'cdb_cn_company_save')) {
			return;
		}
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id)) return;

		$fields = self::fields();

		foreach ($fields as $key => [$label, $type]) {
			if (!array_key_exists($key, $_POST)) continue;

			$raw = $_POST[$key];

			if ($type === 'textarea') {
				$val = wp_kses_post($raw);
			} else {
				$val = sanitize_text_field($raw);
			}

			// Normalize Unified Social Credit Code: uppercase, remove spaces
			if ($key === self::META_UCC) {
				$val = strtoupper(preg_replace('/\s+/', '', $val));
			}

			update_post_meta($post_id, $key, $val);
		}

		// Also align post_title with 企业名称 if set (optional)
		$company_name = get_post_meta($post_id, '_cdb_cn_company_name', true);
		if (!empty($company_name) && $post->post_title !== $company_name) {
			remove_action('save_post_' . self::POST_TYPE, [__CLASS__, 'save_meta'], 10);
			wp_update_post([
				'ID' => $post_id,
				'post_title' => $company_name,
			]);
			add_action('save_post_' . self::POST_TYPE, [__CLASS__, 'save_meta'], 10, 3);
		}
	}

	/**
	 * Sync post_name (slug) from Unified Social Credit Code before insert/update.
	 * - If UCC is empty: do nothing
	 * - If UCC exists: force slug to UCC (unique if necessary)
	 */
	public static function sync_slug_from_ucc_pre_insert($data, $postarr) {
		if (empty($postarr['post_type']) || $postarr['post_type'] !== self::POST_TYPE) return $data;

		$post_id = isset($postarr['ID']) ? (int)$postarr['ID'] : 0;

		// Read UCC from POST first (admin save), else from existing meta (programmatic update)
		$ucc = '';
		if (isset($_POST[self::META_UCC])) {
			$ucc = strtoupper(preg_replace('/\s+/', '', sanitize_text_field($_POST[self::META_UCC])));
		} elseif ($post_id) {
			$ucc = get_post_meta($post_id, self::META_UCC, true);
			$ucc = strtoupper(preg_replace('/\s+/', '', (string)$ucc));
		}

		if (!$ucc) return $data;

		// Validate characters: Unified Social Credit Code is typically 18 chars [0-9A-Z]
		$ucc_clean = preg_replace('/[^0-9A-Z]/', '', $ucc);
		if (!$ucc_clean) return $data;

		// Make unique slug
		$base_slug = $ucc_clean;
		$unique_slug = wp_unique_post_slug($base_slug, $post_id, $data['post_status'] ?? 'publish', self::POST_TYPE, 0);

		$data['post_name'] = $unique_slug;

		return $data;
	}

	public static function post_type_link_filter($post_link, $post) {
		if (!$post || $post->post_type !== self::POST_TYPE) return $post_link;
		// default is fine; this hook kept for future extension
		return $post_link;
	}

	public static function columns($columns) {
		$new = [];
		foreach ($columns as $k => $v) {
			$new[$k] = $v;
			if ($k === 'title') {
				$new['cdbcn_ucc'] = '统一社会信用代码';
				$new['cdbcn_status'] = '登记状态';
			}
		}
		return $new;
	}

	public static function columns_render($column, $post_id) {
		if ($column === 'cdbcn_ucc') {
			$ucc = get_post_meta($post_id, self::META_UCC, true);
			echo esc_html($ucc);
		}
		if ($column === 'cdbcn_status') {
			$st = get_post_meta($post_id, '_cdb_cn_registration_status', true);
			echo esc_html($st);
		}
	}
}

CDB_CN_Company_Plugin::init();
