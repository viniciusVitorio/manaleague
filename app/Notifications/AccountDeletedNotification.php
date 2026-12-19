<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirma a exclusão da conta no endereço que ela usava (o endereço já foi apagado do banco). */
class AccountDeletedNotification extends Notification
{
    public function __construct(private readonly string $name) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Sua conta foi excluída — ManaLeague')
            ->greeting('Olá, '.$this->name.'!')
            ->line('A sua conta no ManaLeague foi excluída, como você pediu. Seus dados pessoais, decks e coleção foram apagados.')
            ->line('Nas partidas que você jogou, seu nome agora aparece como "Jogador removido".')
            ->line('A exclusão não pode ser desfeita. Se quiser voltar a jogar, é só criar uma conta nova.')
            ->salutation('Equipe ManaLeague');
    }
}
