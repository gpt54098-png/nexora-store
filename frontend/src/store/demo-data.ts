// Demo catalogue for the static browser demo (Cloudflare Pages).
// Values are the ones the app's own DemoSeeder produced; nothing here is real
// stock or a real price. Do not use this file in the server build.

export const DEMO_CATEGORIES = {
  "categories": [
    {
      "id": 1,
      "name": "شوكولاتة داكنة",
      "slug": "demo-c896d6e19fa81d50f0d5ef3761b07470",
      "image_path": "/demo/category-dark.jpg",
      "sort_order": 0,
      "is_active": true,
      "created_at": "2026-12-18T19:59:52.000000Z",
      "updated_at": "2026-12-18T19:59:52.000000Z",
      "products_count": 3
    },
    {
      "id": 2,
      "name": "شوكولاتة بالحليب",
      "slug": "demo-f53bc1806a9237a661bedcb979fca232",
      "image_path": "/demo/category-milk.jpg",
      "sort_order": 0,
      "is_active": true,
      "created_at": "2026-12-18T19:59:52.000000Z",
      "updated_at": "2026-12-18T19:59:52.000000Z",
      "products_count": 3
    },
    {
      "id": 3,
      "name": "هدايا وعلب",
      "slug": "demo-4b1cb995d172ad2d6cb1603872c52c65",
      "image_path": "/demo/gift-wood.jpg",
      "sort_order": 0,
      "is_active": true,
      "created_at": "2026-12-18T19:59:52.000000Z",
      "updated_at": "2026-12-18T19:59:52.000000Z",
      "products_count": 3
    },
    {
      "id": 4,
      "name": "خامات وطهي",
      "slug": "demo-e3504a6cd0bbdfd6e73017a893ca105e",
      "image_path": "/demo/couverture.jpg",
      "sort_order": 0,
      "is_active": true,
      "created_at": "2026-12-18T19:59:52.000000Z",
      "updated_at": "2026-12-18T19:59:52.000000Z",
      "products_count": 2
    },
    {
      "id": 5,
      "name": "جملة وكراتين",
      "slug": "demo-d46f7d471a072d556c5d4c071751b745",
      "image_path": "/demo/crates.jpg",
      "sort_order": 0,
      "is_active": true,
      "created_at": "2026-12-18T19:59:52.000000Z",
      "updated_at": "2026-12-18T19:59:52.000000Z",
      "products_count": 1
    }
  ]
} as const;

export const DEMO_PRODUCTS = {
  "current_page": 1,
  "data": [
    {
      "id": 3,
      "name": "ترافل داكن بالكاكاو",
      "category_id": 1,
      "brand": "نوار كاكاو",
      "image_path": "/demo/truffle-dark.jpg",
      "images": [
        "/demo/truffle-dark.jpg"
      ],
      "package_label": "علبة ١٢ قطعة",
      "weight_grams": 150,
      "box": {
        "quantity": 12,
        "price": 520
      },
      "carton": {
        "quantity": 144,
        "price": 4300
      },
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 45,
      "available": 60,
      "is_out": false,
      "description": "ترافل بقلب جاناش داكن ومغطى بمسحوق كاكاو. يُحفظ بارد ويُقدّم في درجة حرارة الغرفة."
    },
    {
      "id": 5,
      "name": "شوكولاتة بالبندق",
      "category_id": 2,
      "brand": "ميزون بلان",
      "image_path": "/demo/hazelnut.jpg",
      "images": [
        "/demo/hazelnut.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 250,
        "price": 145
      },
      "carton": {
        "quantity": 5000,
        "price": 2000
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 520,
      "available": 3750,
      "is_out": false,
      "description": "بندق محمّص كامل داخل شوكولاتة بالحليب، قرمشة واضحة مع كل قضمة."
    },
    {
      "id": 6,
      "name": "شوكولاتة بالتوت الأحمر",
      "category_id": 2,
      "brand": "ميزون بلان",
      "image_path": "/demo/strawberry.jpg",
      "images": [
        "/demo/strawberry.jpg"
      ],
      "package_label": "علبة ٩ قطعة",
      "weight_grams": 120,
      "box": {
        "quantity": 9,
        "price": 450
      },
      "carton": null,
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 55,
      "available": 40,
      "is_out": false,
      "description": "توت أحمر مجفف داخل شوكولاتة داكنة — حموضة خفيفة تكسر حلاوة الشوكولاتة."
    },
    {
      "id": 4,
      "name": "شوكولاتة بالحليب كلاسيك",
      "category_id": 2,
      "brand": "ميزون بلان",
      "image_path": "/demo/milk-bars.jpg",
      "images": [
        "/demo/milk-bars.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 250,
        "price": 115
      },
      "carton": {
        "quantity": 5000,
        "price": 1650
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 420,
      "available": 9000,
      "is_out": false,
      "description": "حليب كامل وكاكاو متوازن — الطعم اللي بيتذكّر منه الكبار والصغار."
    },
    {
      "id": 1,
      "name": "شوكولاتة داكنة ٧٠٪",
      "category_id": 1,
      "brand": "نوار كاكاو",
      "image_path": "/demo/dark-70.jpg",
      "images": [
        "/demo/dark-70.jpg",
        "/demo/hero-dark.jpg",
        "/demo/category-dark.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 250,
        "price": 130
      },
      "carton": {
        "quantity": 5000,
        "price": 1850
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 480,
      "available": 11500,
      "is_out": false,
      "description": "كاكاو أحادي المنشأ، تحميص هادي، ونهاية طويلة من غير مرارة. تُقطّع من بلوك طازج كل يوم."
    },
    {
      "id": 2,
      "name": "شوكولاتة داكنة ٨٥٪",
      "category_id": 1,
      "brand": "نوار كاكاو",
      "image_path": "/demo/dark-85.jpg",
      "images": [
        "/demo/dark-85.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 250,
        "price": 150
      },
      "carton": {
        "quantity": 5000,
        "price": 2150
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 560,
      "available": 6000,
      "is_out": false,
      "description": "نسبة كاكاو عالية وقوام كثيف، للي بيحب الطعم الجاف والقوي."
    },
    {
      "id": 8,
      "name": "علبة برالين مشكل ٢٤ قطعة",
      "category_id": 3,
      "brand": "كاكاو هاوس",
      "image_path": "/demo/praline-box.jpg",
      "images": [
        "/demo/praline-box.jpg",
        "/demo/truffle-gold.jpg"
      ],
      "package_label": "قطعة",
      "weight_grams": 300,
      "box": {
        "quantity": 1,
        "price": 620
      },
      "carton": {
        "quantity": 12,
        "price": 5900
      },
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 620,
      "available": 18,
      "is_out": false,
      "description": "٢٤ قطعة من البرالين بحشوات البندق والكراميل والقهوة، في علبة مقسّمة."
    },
    {
      "id": 9,
      "name": "علبة ترافل ذهبي",
      "category_id": 3,
      "brand": "كاكاو هاوس",
      "image_path": "/demo/truffle-gold.jpg",
      "images": [
        "/demo/truffle-gold.jpg"
      ],
      "package_label": "قطعة",
      "weight_grams": 250,
      "box": {
        "quantity": 1,
        "price": 480
      },
      "carton": {
        "quantity": 12,
        "price": 4500
      },
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 480,
      "available": 0,
      "is_out": true,
      "description": "ترافل مغلّف بورق ذهبي — أكتر علبة بتتطلب في المناسبات."
    },
    {
      "id": 7,
      "name": "علبة هدايا خشب فاخرة",
      "category_id": 3,
      "brand": "كاكاو هاوس",
      "image_path": "/demo/gift-wood.jpg",
      "images": [
        "/demo/gift-wood.jpg",
        "/demo/truffle-dark.jpg"
      ],
      "package_label": "قطعة",
      "weight_grams": 500,
      "box": {
        "quantity": 1,
        "price": 950
      },
      "carton": {
        "quantity": 6,
        "price": 4700
      },
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 950,
      "available": 12,
      "is_out": false,
      "description": "علبة خشب بإغلاق مغناطيسي، ٢٤ قطعة مشكلة، ومعاها كارت إهداء بخط اليد."
    },
    {
      "id": 11,
      "name": "كاكاو خام غير محلى",
      "category_id": 4,
      "brand": "نوار كاكاو",
      "image_path": "/demo/cocoa.jpg",
      "images": [
        "/demo/cocoa.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 250,
        "price": 90
      },
      "carton": {
        "quantity": 5000,
        "price": 1350
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 340,
      "available": 3000,
      "is_out": false,
      "description": "مسحوق كاكاو طبيعي غير محلى، دهني قليلًا — للمخبوزات والمشروبات."
    },
    {
      "id": 12,
      "name": "كرتونة شوكولاتة مشكلة (١٢ علبة)",
      "category_id": 5,
      "brand": "نوار كاكاو",
      "image_path": "/demo/crates.jpg",
      "images": [
        "/demo/crates.jpg"
      ],
      "package_label": "قطعة",
      "weight_grams": 3600,
      "box": {
        "quantity": 1,
        "price": 4200
      },
      "carton": {
        "quantity": 1,
        "price": 4200
      },
      "sale_mode": "piece",
      "base_unit": "piece",
      "retail_price": 4200,
      "available": 8,
      "is_out": false,
      "description": "كرتونة جملة فيها ١٢ علبة مشكلة — سعر الكرتونة للجملة فقط."
    },
    {
      "id": 10,
      "name": "كوفيرتير داكن ٧٠٪",
      "category_id": 4,
      "brand": "كاكاو هاوس",
      "image_path": "/demo/couverture.jpg",
      "images": [
        "/demo/couverture.jpg"
      ],
      "package_label": "بالكيلو",
      "weight_grams": null,
      "box": {
        "quantity": 500,
        "price": 190
      },
      "carton": {
        "quantity": 5000,
        "price": 1500
      },
      "sale_mode": "weight",
      "base_unit": "gram",
      "retail_price": 390,
      "available": 15000,
      "is_out": false,
      "description": "أقراص كوفيرتير للتقطيع والصب — تلميع ممتاز وثبات في درجة حرارة الصالون."
    }
  ],
  "first_page_url": "http://nexorastore-rpjph8xv.back4.app/api/store/products?page=1",
  "from": 1,
  "last_page": 1,
  "last_page_url": "http://nexorastore-rpjph8xv.back4.app/api/store/products?page=1",
  "links": [
    {
      "url": null,
      "label": "pagination.previous",
      "page": null,
      "active": false
    },
    {
      "url": "http://nexorastore-rpjph8xv.back4.app/api/store/products?page=1",
      "label": "1",
      "page": 1,
      "active": true
    },
    {
      "url": null,
      "label": "pagination.next",
      "page": null,
      "active": false
    }
  ],
  "next_page_url": null,
  "path": "http://nexorastore-rpjph8xv.back4.app/api/store/products",
  "per_page": 60,
  "prev_page_url": null,
  "to": 12,
  "total": 12
} as const;

export const DEMO_ZONES = {
  "zones": [
    {
      "id": 1,
      "name": "الزرقا والمركز",
      "fee": 30,
      "free_over": 500,
      "min_order": 250,
      "delivery_time": "نفس اليوم"
    },
    {
      "id": 2,
      "name": "دمياط / دمياط الجديدة / رأس البر",
      "fee": 50,
      "free_over": 750,
      "min_order": 250,
      "delivery_time": "اليوم اللي بعده"
    },
    {
      "id": 3,
      "name": "الدلتا",
      "fee": 70,
      "free_over": 1000,
      "min_order": 500,
      "delivery_time": "٢–٣ أيام"
    },
    {
      "id": 4,
      "name": "باقي مصر",
      "fee": 140,
      "free_over": 1500,
      "min_order": 500,
      "delivery_time": "٣–٥ أيام"
    }
  ]
} as const;

export const DEMO_PAYMENT_METHODS = {
  "methods": [
    {
      "key": "cash",
      "label": "الدفع عند الاستلام",
      "number": null,
      "available": true
    }
  ]
} as const;

export const DEMO_SETTINGS = {
  "store": {
    "phone": null,
    "whatsapp": null,
    "hours": null
  },
  "payments": {
    "wallets_enabled": false,
    "vodafone_cash": null,
    "instapay": null
  }
} as const;
