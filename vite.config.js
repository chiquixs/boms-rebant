import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',

                'resources/css/activity-logs.css',
                'resources/css/admin.css',
                'resources/css/categories.css',
                'resources/css/dashboard.css',
                'resources/css/inventory.css',
                'resources/css/inventory-history.css',
                'resources/css/login.css',
                'resources/css/materials.css',
                'resources/css/material-shortage.css',
                'resources/css/order-detail.css',
                'resources/css/orders.css',
                'resources/css/owner.css',
                'resources/css/owner-activity-log.css',
                'resources/css/owner-dashboard.css',
                'resources/css/owner-master-data.css',
                'resources/css/owner-sales-report.css',
                'resources/css/owner-user-management.css',
                'resources/css/procurement.css',
                'resources/css/procurement-detail.css',
                'resources/css/product-bom.css',
                'resources/css/production-dashboard.css',
                'resources/css/production-execution-modal.css',
                'resources/css/production-history.css',
                'resources/css/production-queue.css',
                'resources/css/products.css',
                'resources/css/produksi.css',
                'resources/css/stock-planning.css',
                'resources/css/suppliers.css',

                'resources/js/owner-activity-log.js',
                'resources/js/owner-master-data.js',
                'resources/js/owner-sales-report.js',
                'resources/js/owner-user-management.js',
                'resources/js/ui-effects.js'
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],

    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },

    build: {
        cssMinify: false,
    },
});
