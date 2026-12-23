<?php

namespace App\Utils;

/**
 * PosInnova: the items of the "Actions" menu of the sales, purchases and sale returns lists, in one place, so that
 * the lists (SellController, PurchaseController, SellReturnController, ProductController) and "Find an invoice" /
 * "Find a product" in the activity bubble (DocumentFinder, ProductFinder) always offer the same actions with the same rights.
 * Each method returns the <li> items (no <ul>); the code is the lists' own, moved here unchanged.
 * $row needs: id, type, is_direct_sale, document, shipping_status, payment_status (sell); id, document, status,
 * payment_status (purchase); id, parent_sale_id, payment_status (return).
 */
class ListActions
{
    public static function sell($row, $only_shipments = false, $is_admin = false, $sale_type = null)
    {
        $html = '';
        if (auth()->user()->can('sell.view') || auth()->user()->can('direct_sell.view') || auth()->user()->can('view_own_sell_only')) {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-eye" aria-hidden="true"></i> '.__('messages.view').'</a></li>';
        }
        if (! $only_shipments) {
            if ($row->is_direct_sale == 0) {
                if (auth()->user()->can('sell.update')) {
                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellPosController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                }
            } elseif ($row->type == 'sales_order') {
                if (auth()->user()->can('so.update')) {
                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                }
            } else {
                if (auth()->user()->can('direct_sell.update')) {
                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                }
            }

            $delete_link = '<li><a href="'.action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$row->id]).'" class="delete-sale"><i class="fas fa-trash"></i> '.__('messages.delete').'</a></li>';
            if ($row->is_direct_sale == 0) {
                if (auth()->user()->can('sell.delete')) {
                    $html .= $delete_link;
                }
            } elseif ($row->type == 'sales_order') {
                if (auth()->user()->can('so.delete')) {
                    $html .= $delete_link;
                }
            } else {
                if (auth()->user()->can('direct_sell.delete')) {
                    $html .= $delete_link;
                }
            }
        }

        // PosInnova: money received on an order before its invoice (App\Utils\OrderDeposits)
        if (! $only_shipments && $row->type == 'sales_order') {
            if (auth()->user()->can('sell.payments') || auth()->user()->can('edit_sell_payment')) {
                $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\OrderDepositController::class, 'show'], [$row->id]).'" class="btn-modal od-open" data-container=".view_modal"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> '.__('shopkit.dep_title').'</a></li>';
            }
            if ($row->status != 'completed' && auth()->user()->can('direct_sell.access')) {
                $html .= '<li><a href="'.action([\App\Http\Controllers\SellController::class, 'create']).'?sales_order='.$row->id.'" class="od-invoice"><i class="fas fa-file-invoice" aria-hidden="true"></i> '.__('shopkit.dep_invoice').'</a></li>';
            }
            $html .= '<li><a href="'.action([\App\Http\Controllers\OrderDepositController::class, 'paper'], [$row->id]).'" target="_blank" rel="noopener" class="od-paper"><i class="fas fa-print" aria-hidden="true"></i> '.__('shopkit.dep_print').'</a></li>';
        }

        if (config('constants.enable_download_pdf') && auth()->user()->can('print_invoice') && $sale_type != 'sales_order') {
            $html .= '<li><a href="'.route('sell.downloadPdf', [$row->id]).'" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.download_pdf').'</a></li>';

            if (! empty($row->shipping_status)) {
                $html .= '<li><a href="'.route('packing.downloadPdf', [$row->id]).'" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.download_paking_pdf').'</a></li>';
            }
        }

        if (auth()->user()->can('sell.view') || auth()->user()->can('direct_sell.access')) {
            if (! empty($row->document)) {
                $document_name = ! empty(explode('_', $row->document, 2)[1]) ? explode('_', $row->document, 2)[1] : $row->document;
                $html .= '<li><a href="'.url('uploads/documents/'.$row->document).'" download="'.$document_name.'"><i class="fas fa-download" aria-hidden="true"></i>'.__('purchase.download_document').'</a></li>';
                if (isFileImage($document_name)) {
                    $html .= '<li><a href="#" data-href="'.url('uploads/documents/'.$row->document).'" class="view_uploaded_document"><i class="fas fa-image" aria-hidden="true"></i>'.__('lang_v1.view_document').'</a></li>';
                }
            }
        }

        if ($is_admin || auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'editShipping'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-truck" aria-hidden="true"></i>'.__('lang_v1.edit_shipping').'</a></li>';
        }

        if ($row->type == 'sell') {
            if (auth()->user()->can('print_invoice')) {
                $html .= '<li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.print_invoice').'</a></li>
                    <li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'?package_slip=true"><i class="fas fa-file-alt" aria-hidden="true"></i> '.__('lang_v1.packing_slip').'</a></li>';

                $html .= '<li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'?delivery_note=true"><i class="fas fa-file-alt" aria-hidden="true"></i> '.__('lang_v1.delivery_note').'</a></li>';
            }
            // PosInnova: a patient's bill made during a visit: every bill of that visit on one receipt (App\Utils\PatientReceipt)
            if (! empty($row->visit_id) && \App\Utils\PatientReceipt::canPrint()) {
                $html .= '<li><a href="'.action([\App\Http\Controllers\ClinicReceiptController::class, 'visit'], [$row->visit_id]).'?print=1" target="_blank" rel="noopener" class="pr-visit-receipt"><i class="fas fa-receipt" aria-hidden="true"></i> '.__('preceipt.btn_visit').'</a></li>';
            }
            // PosInnova: the receipt on the customer's WhatsApp, ready to send (App\Utils\CustomerWhatsApp)
            if ($row->status == 'final' && empty($row->is_suspend)) {
                $html .= '<li><a href="'.action([\App\Http\Controllers\CustomerWhatsAppController::class, 'sale'], [$row->id]).'" target="_blank" rel="noopener" class="cw-sale-wa"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#16a34a;"></i> '.__('custwa.action_receipt').'</a></li>';
                // PosInnova: a sale being delivered: the customer told when it comes (App\Utils\Deliveries)
                if (! empty($row->shipping_status) && in_array($row->shipping_status, \App\Utils\Deliveries::TOLD, true)) {
                    $html .= '<li><a href="'.action([\App\Http\Controllers\CustomerWhatsAppController::class, 'delivery'], [$row->id]).'" target="_blank" rel="noopener" class="cw-delivery-wa"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#16a34a;"></i> '.__('custwa.action_delivery').'</a></li>';
                }
            }
            $html .= '<li class="divider"></li>';
            if (! $only_shipments) {
                if ($row->is_direct_sale == 0 && ! auth()->user()->can('sell.update') &&
                auth()->user()->can('edit_pos_payment')) {
                    $html .= '<li><a href="'.route('edit-pos-payment', [$row->id]).'" 
                    ><i class="fas fa-money-bill-alt"></i> '.__('lang_v1.add_edit_payment').
                    '</a></li>';
                }

                if (auth()->user()->can('sell.payments') ||
                    auth()->user()->can('edit_sell_payment') ||
                    auth()->user()->can('delete_sell_payment')) {
                    if ($row->payment_status != 'paid') {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->id]).'" class="add_payment_modal"><i class="fas fa-money-bill-alt"></i> '.__('purchase.add_payment').'</a></li>';
                    }

                    $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->id]).'" class="view_payment_modal"><i class="fas fa-money-bill-alt"></i> '.__('purchase.view_payments').'</a></li>';
                }

                if (auth()->user()->can('sell.create') || auth()->user()->can('direct_sell.access')) {
                    // $html .= '<li><a href="' . action([\App\Http\Controllers\SellController::class, 'duplicateSell'], [$row->id]) . '"><i class="fas fa-copy"></i> ' . __("lang_v1.duplicate_sell") . '</a></li>';

                    $html .= '<li><a href="'.action([\App\Http\Controllers\SellReturnController::class, 'add'], [$row->id]).'"><i class="fas fa-undo"></i> '.__('lang_v1.sell_return').'</a></li>

                    <li><a href="'.action([\App\Http\Controllers\SellPosController::class, 'showInvoiceUrl'], [$row->id]).'" class="view_invoice_url"><i class="fas fa-eye"></i> '.__('lang_v1.view_invoice_url').'</a></li>';
                }
            }

            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'new_sale']).'" class="btn-modal" data-container=".view_modal"><i class="fa fa-envelope" aria-hidden="true"></i>'.__('lang_v1.new_sale_notification').'</a></li>';
        } else {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'viewMedia'], ['model_id' => $row->id, 'model_type' => \App\Transaction::class, 'model_media_type' => 'shipping_document']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-paperclip" aria-hidden="true"></i>'.__('lang_v1.shipping_documents').'</a></li>';
        }

        return $html;
    }

    public static function purchase($row)
    {
        $html = '';
        if (auth()->user()->can('purchase.view')) {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';
        }
        if (auth()->user()->can('purchase.view')) {
            $html .= '<li><a href="#" class="print-invoice" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'printInvoice'], [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i>'.__('messages.print').'</a></li>';
        }
        if (auth()->user()->can('purchase.update')) {
            $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i>'.__('messages.edit').'</a></li>';
        }
        if (auth()->user()->can('purchase.delete')) {
            $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseController::class, 'destroy'], [$row->id]).'" class="delete-purchase"><i class="fas fa-trash"></i>'.__('messages.delete').'</a></li>';
        }

        $html .= '<li><a href="'.action([\App\Http\Controllers\LabelsController::class, 'show']).'?purchase_id='.$row->id.'" data-toggle="tooltip" title="'.__('lang_v1.label_help').'"><i class="fas fa-barcode"></i>'.__('barcode.labels').'</a></li>';

        if (auth()->user()->can('purchase.view') && ! empty($row->document)) {
            $document_name = ! empty(explode('_', $row->document, 2)[1]) ? explode('_', $row->document, 2)[1] : $row->document;
            $html .= '<li><a href="'.url('uploads/documents/'.$row->document).'" download="'.$document_name.'"><i class="fas fa-download" aria-hidden="true"></i>'.__('purchase.download_document').'</a></li>';
            if (isFileImage($document_name)) {
                $html .= '<li><a href="#" data-href="'.url('uploads/documents/'.$row->document).'" class="view_uploaded_document"><i class="fas fa-image" aria-hidden="true"></i>'.__('lang_v1.view_document').'</a></li>';
            }
        }

        if (auth()->user()->can('purchase.payments') ||
            auth()->user()->can('edit_purchase_payment') ||
            auth()->user()->can('delete_purchase_payment')) {
            $html .= '<li class="divider"></li>';
            if ($row->payment_status != 'paid') {
                $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->id]).'" class="add_payment_modal"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('purchase.add_payment').'</a></li>';
            }

            $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->id]).
            '" class="view_payment_modal"><i class="fas fa-money-bill-alt" aria-hidden="true" ></i>'.__('purchase.view_payments').'</a></li>';
        }

        if (auth()->user()->can('purchase.update')) {
            $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseReturnController::class, 'add'], [$row->id]).
            '"><i class="fas fa-undo" aria-hidden="true" ></i>'.__('lang_v1.purchase_return').'</a></li>';
        }

        if (auth()->user()->can('purchase.update') || auth()->user()->can('purchase.update_status')) {
            $html .= '<li><a href="#" data-purchase_id="'.$row->id.
            '" data-status="'.$row->status.'" class="update_status"><i class="fas fa-edit" aria-hidden="true" ></i>'.__('lang_v1.update_status').'</a></li>';
        }

        if ($row->status == 'ordered') {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'new_order']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.new_order_notification').'</a></li>';
        } elseif ($row->status == 'received') {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'items_received']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.item_received_notification').'</a></li>';
        } elseif ($row->status == 'pending') {
            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'items_pending']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.item_pending_notification').'</a></li>';
        }

        return $html;
    }

    public static function sellReturn($row)
    {
        $html = '<li>
                    <a href="#" class="btn-modal" data-container=".view_modal"
                        data-href="' . action('App\Http\Controllers\SellReturnController@show', [$row->parent_sale_id]) . '">
                        <i class="fas fa-eye" aria-hidden="true"></i> ' . __('messages.view') . '
                    </a>
                </li>
                <li>
                    <a href="' . action('App\Http\Controllers\SellReturnController@add', [$row->parent_sale_id]) . '">
                        <i class="fa fa-edit" aria-hidden="true"></i> ' . __('messages.edit') . '
                    </a>
                </li>
                <li>
                    <a href="' . action('App\Http\Controllers\SellReturnController@destroy', [$row->id]) . '" class="delete_sell_return">
                        <i class="fa fa-trash" aria-hidden="true"></i> ' . __('messages.delete') . '
                    </a>
                </li>
                <li>
                    <a href="#" class="print-invoice" data-href="' . action('App\Http\Controllers\SellReturnController@printInvoice', [$row->id]) . '">
                        <i class="fa fa-print" aria-hidden="true"></i> ' . __('messages.print') . '
                    </a>
                </li>';
        if ($row->payment_status != 'paid') {
            $html .= '<li>
                    <a href="' . action('App\Http\Controllers\TransactionPaymentController@addPayment', [$row->id]) . '" class="add_payment_modal">
                        <i class="fas fa-money-bill-alt"></i> ' . __('purchase.add_payment') . '
                    </a>
                </li>';
        }
        $html .= '<li>
                    <a href="' . action('App\Http\Controllers\TransactionPaymentController@show', [$row->id]) . '" class="view_payment_modal">
                        <i class="fas fa-money-bill-alt"></i> ' . __('purchase.view_payments') . '
                    </a>
                </li>';

        return $html;
    }

    /** $row needs: id, is_inactive, enable_stock, media (a collection, may be empty). */
    public static function product($row, $selling_price_group_count = 0)
    {
        $html = '<li><a href="'.action([\App\Http\Controllers\LabelsController::class, 'show']).'?product_id='.$row->id.'" data-toggle="tooltip" title="'.__('lang_v1.label_help').'"><i class="fa fa-barcode"></i> '.__('barcode.labels').'</a></li>';

        if (auth()->user()->can('product.view')) {
            $html .=
            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'view'], [$row->id]).'" class="view-product"><i class="fa fa-eye"></i> '.__('messages.view').'</a></li>';
        }

        if (auth()->user()->can('product.update')) {
            $html .=
            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'edit'], [$row->id]).'"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</a></li>';
        }

        if (auth()->user()->can('product.delete')) {
            $html .=
            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'destroy'], [$row->id]).'" class="delete-product"><i class="fa fa-trash"></i> '.__('messages.delete').'</a></li>';
        }

        if ($row->is_inactive == 1) {
            $html .=
            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'activate'], [$row->id]).'" class="activate-product"><i class="fas fa-check-circle"></i> '.__('lang_v1.reactivate').'</a></li>';
        }

        $html .= '<li class="divider"></li>';

        if ($row->enable_stock == 1 && auth()->user()->can('product.opening_stock')) {
            $html .=
            '<li><a href="#" data-href="'.action([\App\Http\Controllers\OpeningStockController::class, 'add'], ['product_id' => $row->id]).'" class="add-opening-stock"><i class="fa fa-database"></i> '.__('lang_v1.add_edit_opening_stock').'</a></li>';
        }

        if (auth()->user()->can('product.view')) {
            $html .=
            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'productStockHistory'], [$row->id]).'"><i class="fas fa-history"></i> '.__('lang_v1.product_stock_history').'</a></li>';
        }

        if (auth()->user()->can('product.create')) {
            if ($selling_price_group_count > 0) {
                $html .=
                '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'addSellingPrices'], [$row->id]).'"><i class="fas fa-money-bill-alt"></i> '.__('lang_v1.add_selling_price_group_prices').'</a></li>';
            }

            $html .=
                '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'create'], ['d' => $row->id]).'"><i class="fa fa-copy"></i> '.__('lang_v1.duplicate_product').'</a></li>';
        }

        if (! empty($row->media->first())) {
            $html .=
                '<li><a href="'.$row->media->first()->display_url.'" download="'.$row->media->first()->display_name.'"><i class="fas fa-download"></i> '.__('lang_v1.product_brochure').'</a></li>';
        }

        return $html;
    }
}
