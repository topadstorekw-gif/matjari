<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** بريد «المنتج توفر من جديد» لقائمة «أعلمني عند التوفر» */
class BackInStockEmail extends Mailable
{
    public function __construct(public array $product, public string $storeName, public string $storeUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "عاد للمخزون: {$this->product['name']} — {$this->storeName}");
    }

    public function content(): Content
    {
        return new Content(html: 'emails.back-in-stock', text: 'emails.back-in-stock-text');
    }
}
