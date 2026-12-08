<?php

namespace App\Services;

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\EscposImage;

class PrinterService
{
    public function printReceipt($receipt_printer, $data)
    {
        $text = $this->receiptText($data, (int) $receipt_printer->char_per_line);
        // ESC/POS code pages cannot encode the new sign. Keep amounts readable.
        $text = str_replace("\u{20C4}", 'OMR', $text);
        $profile = CapabilityProfile::load($receipt_printer->capability_profile);
        $connector = $this->getConnector($receipt_printer);
        $printer = new Printer($connector, $profile);

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        // if (isset($data['shop_logo'])) {
        //     $logo = EscposImage::load($data['shop_logo']);
        //     $printer->bitImage($logo);
        // }

        $printer->text($text . "\n");

        // if (isset($data['barcode'])) {
        //     $printer->barcode($data['barcode'], Printer::BARCODE_CODE128);
        // }
        // if (isset($data['qrcode'])) {
        //     $printer->qrCode($data['qrcode'], Printer::QR_ECLEVEL_L, 6, Printer::QR_MODEL_2);
        // }

        $printer->cut();
        $printer->close();
    }

    /** Format without opening a device, so browser and direct-print receipts can be verified together. */
    public function receiptText(array $data, int $width = 48): string
    {
        $width = max(12, min(256, $width));
        $line = function ($char = "-") use ($width) {
            return str_repeat($char, $width) . "\n";
        };
        // Measure display columns rather than bytes; wide Unicode glyphs count
        // twice. Long labels never run into the amount or escape the paper width.
        $wrapLines = function ($text) use ($width) {
            $result = [];
            foreach (preg_split('/\R/u', (string) $text) ?: [''] as $paragraph) {
                while (mb_strwidth($paragraph, 'UTF-8') > $width) {
                    $part = mb_strimwidth($paragraph, 0, $width, '', 'UTF-8');
                    $result[] = $part;
                    $paragraph = mb_substr($paragraph, mb_strlen($part, 'UTF-8'), null, 'UTF-8');
                }
                $result[] = $paragraph;
            }
            return $result;
        };
        $wrapText = function ($label, $text) use ($wrapLines) {
            return implode("\n", $wrapLines($label . $text)) . "\n";
        };
        $center = function ($text) use ($width, $wrapLines) {
            $result = '';
            foreach ($wrapLines($text) as $part) {
                $spaces = $width - mb_strwidth($part, 'UTF-8');
                $result .= str_repeat(' ', (int) floor($spaces / 2)) . $part . "\n";
            }
            return $result;
        };
        $leftRight = function ($left, $right) use ($width, $wrapLines) {
            $left = trim((string) $left);
            $right = trim((string) $right);
            $spaces = $width - mb_strwidth($left, 'UTF-8') - mb_strwidth($right, 'UTF-8');
            if ($spaces >= 1 && !preg_match('/\R/u', $left . $right)) {
                return $left . str_repeat(' ', $spaces) . $right . "\n";
            }
            $result = $left === '' ? '' : implode("\n", $wrapLines($left)) . "\n";
            foreach ($wrapLines($right) as $part) {
                $result .= str_repeat(' ', $width - mb_strwidth($part, 'UTF-8')) . $part . "\n";
            }
            return $result;
        };
        $decimal = max(0, min(10, (int) ($data['decimal'] ?? 2)));
        $amount = function ($value, ?int $precision = null) use ($decimal) {
            return number_format((float) $value, $precision ?? $decimal, '.', ',');
        };

        // build receipt text
        $text = '';
        if (isset($data['shop_name'])) {
            $text .= $center($data['shop_name']);
        }
        if (isset($data['shop_address'])) {
            $text .= $center(__('db.Address').': '.$data['shop_address']);
        }
        if (isset($data['shop_phone'])) {
            $text .= $center(__('db.Phone Number').': '.$data['shop_phone']);
        }
        $text .= $line();
        $text .= $leftRight(__('db.date').': ', $data['date']);
        if (strtoupper((string) ($data['currency_code'] ?? '')) === 'OMR') {
            $text .= $leftRight(__('db.Currency').': ', 'OMR');
        }
        if (isset($data['reference'])) {
            $text .= $leftRight(__('db.reference').': ', $data['reference']);
        }
        if (isset($data['customer'])) {
            $text .= $leftRight(__('db.customer').': ', $data['customer']);
        }
        if (isset($data['table'])) {
            $text .= $leftRight(__('db.table').': ', $data['table']);
        }
        if (isset($data['queue'])) {
            $text .= $leftRight(__('db.Queue').': ', $data['queue']);
        }
        if (isset($data['sale_custom_fields'])) {
            foreach ($data['sale_custom_fields'] as $field) {
                $text .= $leftRight($field['label'].': ', $field['value']);
            }
        }
        if (isset($data['customer_custom_fields'])) {
            foreach ($data['customer_custom_fields'] as $field) {
                $text .= $leftRight($field['label'].': ', $field['value']);
            }
        }
        $text .= $line();

        if (isset($data['items'])) {
            foreach ($data['items'] as $item) {
                $text .= $wrapText("", $item['name']); // wrap item name
                if (!empty($item['topping_names'])) {
                    $text .= $wrapText("", $item['topping_names']);
                }
                if (!empty($item['custom_fields'])) {
                    $text .= $wrapText("", $item['custom_fields']);
                }

                $pricing = $item['receipt_discount'] ?? null;
                if (is_array($pricing) && isset($item['qty'])) {
                    $shownPrice = $item['mrp_pricing']['selling_unit_price'] ?? $pricing['unit_price'];
                    $shownDecimals = $item['mrp_pricing']['unit_price_decimals'] ?? $pricing['unit_price_decimals'];
                    $qtyLine = $item['qty'] . (empty($item['unit_code']) ? '' : ' ' . $item['unit_code'])
                        . ' x ' . $amount($shownPrice, $shownDecimals);
                    $text .= $leftRight($qtyLine, $item['subtotal']);
                    if (!empty($data['mrp_savings']['has_mrp']) && !empty($item['mrp_pricing'])) {
                        $mrp = $item['mrp_pricing'];
                        $text .= $leftRight(__('db.Price').': ', $amount($mrp['mrp_unit_price'], $mrp['mrp_price_decimals']));
                        $text .= $leftRight(__('db.Discount').': ', $amount($mrp['item_savings']));
                    } elseif ($pricing['show_details']) {
                        if ($pricing['regular_unit_price'] !== null) {
                            $regular = $amount($pricing['regular_unit_price'], $pricing['regular_price_decimals']);
                            if (!empty($item['unit_code'])) {
                                $regular .= ' / ' . $item['unit_code'];
                            }
                            $text .= $leftRight(__('db.receipt_regular_price').': ', $regular);
                        }
                        $label = !empty($data['mrp_savings']['has_mrp']) ? 'db.Product Discount' : 'db.receipt_item_savings';
                        $text .= $leftRight(__($label).': ', $amount($pricing['item_savings']));
                    }
                    if ($pricing['tax_basis'] !== null) {
                        $basis = $pricing['tax_basis'] === 'exclusive'
                            ? 'db.receipt_unit_prices_exclude_tax' : 'db.receipt_unit_prices_include_tax';
                        $text .= $wrapText('', __($basis));
                        $text .= $leftRight(__('db.Tax').': ', $amount($pricing['line_tax']));
                    } elseif (!empty($item['tax_info'])) {
                        $text .= $wrapText('', trim($item['tax_info']));
                    }
                } else {
                    $text .= $leftRight($item['qtyline'] . ($item['tax_info'] ?? ''), $item['subtotal']);
                }
            }
        }

        $text .= $line();
        if (isset($data['total_before_tax'])) {
            $subtotalLabel = !empty($data['invoice_discounts_allocated'])
                ? 'db.Total Before Tax' : 'db.receipt_after_item_discounts';
            $text .= $leftRight(__($subtotalLabel).': ', $data['total_before_tax']);
            $hasTax = false;
            foreach (['product_tax', 'igst', 'sgstandcgst', 'order_tax'] as $taxKey) {
                $hasTax = $hasTax || (float) str_replace(',', '', (string) ($data[$taxKey] ?? '0')) > 0;
            }
            if ($hasTax && empty($data['invoice_discounts_allocated'])) {
                $text .= $wrapText('', __('db.Total Before Tax'));
            }
        } else {
            $text .= $leftRight(__('db.Total').': ', $data['total']);
        }
        if (isset($data['igst'])) {
            $text .= $leftRight('IGST: ', $data['igst']);
        }
        elseif (isset($data['sgstandcgst'])) {
            $text .= $leftRight('SGST: ', $data['sgstandcgst']);
            $text .= $leftRight('CGST: ', $data['sgstandcgst']);
        }
        elseif (isset($data['product_tax'])) {
            $text .= $leftRight(__('db.Tax').': ', $data['product_tax']);
        }
        if (isset($data['order_tax'])) {
            $text .= $leftRight(__('db.Order Tax').': ', $data['order_tax']);
        }
        if (isset($data['order_discount'])) {
            $text .= $leftRight(__('db.Order Discount').': ', $data['order_discount']);
        }
        if (isset($data['coupon_discount'])) {
            $text .= $leftRight(__('db.Coupon Discount').': ', $data['coupon_discount']);
        }
        if (isset($data['shipping_cost'])) {
            $text .= $leftRight(__('db.Shipping Cost').': ', $data['shipping_cost']);
        }
        if (!empty($data['has_returns'])) {
            $text .= $leftRight(__('db.Original Total').': ', $data['original_grand_total']);
            if (!empty($data['returns'])) {
                foreach ($data['returns'] as $ret) {
                    $text .= $leftRight(__('db.Return').': ' . $ret['reference'], '- ' . $ret['amount']);
                    if (!empty($ret['items'])) {
                        foreach ($ret['items'] as $item) {
                            $itemLine = '  ' . $item['product_name'] . ($item['variant_name'] ? ' (' . $item['variant_name'] . ')' : '');
                            $qtyLine = $item['qty'] . ' ' . $item['unit_code'];
                            $text .= $leftRight($itemLine, $qtyLine);
                        }
                    }
                }
            }
            $text .= $leftRight(__('db.Net Total').': ', $data['net_grand_total']);
            if (isset($data['gross_paid_amount'])) {
                $text .= $leftRight(__('db.Gross Paid').': ', $data['gross_paid_amount']);
            }
            if (!empty($data['total_refunded_amount']) && (float)str_replace(',', '', $data['total_refunded_amount']) > 0) {
                $text .= $leftRight(__('db.Less: Refunded').': ', '- ' . $data['total_refunded_amount']);
                $text .= $leftRight(__('db.Net Paid').': ', $data['net_paid_amount']);
            }
            if (isset($data['remaining_due'])) {
                $text .= $leftRight(__('db.Remaining Due').': ', $data['remaining_due']);
            }
        } else {
            $text .= $leftRight(__('db.grand total').': ', $data['grand_total']);
            if (isset($data['due'])) {
                $text .= $leftRight(__('db.Due').': ', $data['due']);
            }
        }
        if (isset($data['total_due'])) {
            $text .= $leftRight(__('db.Total Due').': ', $data['total_due']);
        }

        if (!empty($data['mrp_savings']['has_mrp'])) {
            $text .= $line();
            $text .= $leftRight(__($data['mrp_savings']['label_key']).': ', $amount($data['mrp_savings']['total_savings']));
        } elseif (!empty($data['receipt_savings']['has_savings'])) {
            $text .= $line();
            $text .= $leftRight(__($data['receipt_savings']['label_key']).': ', $amount($data['receipt_savings']['total_savings']));
            $text .= $wrapText('', __('db.receipt_savings_included'));
        }

        $text .= $line();
        if (isset($data['amount_in_words'])) {
            $text .= $wrapText(__('db.In Words').': ', $data['amount_in_words']);
            $text .= $line();
        }

        if (isset($data['payments'])) {
            foreach ($data['payments'] as $payment) {
                $text .= $leftRight(__('db.Paid By').': ' . $payment['paid_by'] , __('db.Amount').': '. $payment['amount']);
                $text .= $leftRight(__('db.Change').': ', $payment['change']);
            }
        }
        $text .= $line();
        if (isset($data['served_by'])) {
            $text .= $wrapText(__('db.Served By').': ', $data['served_by']);
        }
        $text .= $line();
        if (isset($data['footer_text'])) {
            $text .= $center($data['footer_text']);
        }
        $text .= $line();

        return $text;
    }

    public function getConnector($receipt_printer)
    {
        switch ($receipt_printer->connection_type) {
            case 'windows':
                // Example: smb://PC_NAME/Printer_Share
                return new WindowsPrintConnector($receipt_printer->path);

            case 'linux':
                // Example: /dev/usb/lp0 or /dev/ttyUSB0
                return new FilePrintConnector($receipt_printer->path);

            case 'network':
                // Example: 192.168.0.87:9100
                return new NetworkPrintConnector($receipt_printer->ip_address, $receipt_printer->port);

            default:
                throw new \Exception("Unsupported connection type: {$receipt_printer->connection_type}");
        }
    }
}
