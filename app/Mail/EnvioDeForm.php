<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EnvioDeForm extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */

    public $data;
   public function __construct($data)
{
    $this->data = $data;
}

    /**
     * Build the message.
     *
     * @return $this
     */
   public function build()
{
    // Asunto fijo: nunca sale de lo que escribe el público
    $email = $this->subject('Asunto desde CISNe Web')
        ->view('emails.contact')
        ->with('data', $this->data);

    // respuesta automática al usuario
    if (!empty($this->data['email'])) {
        $email->replyTo($this->data['email'], $this->data['name'] ?? 'Usuario');
    }

    // adjuntar CV
    if (isset($this->data['cv']) && $this->data['cv'] instanceof \Illuminate\Http\UploadedFile) {
        $email->attach(
            $this->data['cv']->getRealPath(),
            [
                'as' => $this->data['cv']->getClientOriginalName(),
                'mime' => $this->data['cv']->getClientMimeType(),
            ]
        );
    }

    return $email;
}
}
