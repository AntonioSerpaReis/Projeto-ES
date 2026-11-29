<?php

namespace App\Support\DemoData;

/**
 * Dados de exemplo das notificações (Figma 11:678 NotificationsPanel, ecrãs 10 e 31).
 * Temporário: substituído pelo NotificationService + Reverb (Fase 6).
 * type: reservation | reminder | payment | catalog | deposit | delivery | damage
 */
class NotificacoesDemo
{
    public static function client(): array
    {
        return [
            ['id' => 1, 'type' => 'reservation', 'title' => 'Reserva #0418 confirmada', 'body' => 'Pagamento recebido. A tua reserva de 12 a 15 dez está confirmada.', 'when' => 'Há 2 h', 'read' => false],
            ['id' => 2, 'type' => 'reminder', 'title' => 'Lembrete de devolução', 'body' => 'A devolução do equipamento da reserva #0391 é amanhã (10 nov) até às 18h00.', 'when' => 'Há 5 h', 'read' => false],
            ['id' => 3, 'type' => 'payment', 'title' => 'Caução retida', 'body' => 'Caução de €300,00 retida com sucesso para a reserva #0418.', 'when' => 'Ontem', 'read' => false],
            ['id' => 4, 'type' => 'catalog', 'title' => 'Novidade no catálogo', 'body' => 'Chegaram novos Moving Heads LED 400W. Vê as condições de aluguer.', 'when' => '02 nov', 'read' => true],
            ['id' => 5, 'type' => 'reservation', 'title' => 'Caução devolvida', 'body' => 'Foram devolvidos €200,00 da reserva #0367. Obrigado!', 'when' => '17 set', 'read' => true],
        ];
    }

    public static function staff(): array
    {
        return [
            ['id' => 11, 'type' => 'delivery', 'title' => 'Nova entrega atribuída', 'body' => 'Reserva #0418 · Parque Urbano de Ponta Delgada, 12 dez às 09:00.', 'when' => 'Há 20 min', 'read' => false],
            ['id' => 12, 'type' => 'reminder', 'title' => 'Levantamento amanhã', 'body' => 'João Silva levanta 3 equipamentos da reserva #0418 às 10:00.', 'when' => 'Há 1 h', 'read' => false],
            ['id' => 13, 'type' => 'damage', 'title' => 'Avaria registada', 'body' => 'Máquina de Fumo 1500W (#EQ-0087) marcada para manutenção.', 'when' => 'Há 3 h', 'read' => false],
            ['id' => 14, 'type' => 'reservation', 'title' => 'Devolução em atraso', 'body' => 'A reserva #0391 devia ter sido devolvida ontem até às 18h00.', 'when' => 'Ontem', 'read' => true],
            ['id' => 15, 'type' => 'payment', 'title' => 'Acerto concluído', 'body' => 'Caução da reserva #0367 libertada na totalidade.', 'when' => '17 set', 'read' => true],
        ];
    }
}
