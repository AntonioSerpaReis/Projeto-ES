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
            // category: entregas | recolhas (separadores do ecrã 31); action: botão opcional
            ['id' => 11, 'type' => 'delivery', 'category' => 'entregas', 'title' => 'Nova entrega atribuída', 'body' => 'Entrega #0433 · Ana Ribeiro · 12 dez, 16:00–17:00 · Fajã de Baixo. Criada após confirmação do pagamento.', 'when' => 'Há 10 min', 'read' => false, 'action' => ['label' => 'Ver entrega', 'href' => '/ops/entregas/433']],
            ['id' => 12, 'type' => 'schedule', 'category' => 'entregas', 'title' => 'Entregas amanhã', 'body' => 'Tens 3 entregas e 2 recolhas agendadas para 12 dez. A rota já está otimizada (38 km, ~1h25).', 'when' => 'Há 1 h', 'read' => false, 'action' => ['label' => 'Ver rota do dia', 'href' => '/ops/entregas']],
            ['id' => 13, 'type' => 'reminder', 'category' => 'entregas', 'title' => 'Entrega reagendada', 'body' => '#0431 · Eventos Ilha Azul passou para 12 dez, 11:30–12:30.', 'when' => 'Ontem', 'read' => true],
            ['id' => 14, 'type' => 'delivery', 'category' => 'entregas', 'title' => 'Nova entrega atribuída', 'body' => '#0431 · Eventos Ilha Azul · Largo do Município, Lagoa.', 'when' => '09 dez', 'read' => true],
            ['id' => 15, 'type' => 'done', 'category' => 'recolhas', 'title' => 'Recolha concluída', 'body' => '#0398 · equipamento devolvido ao armazém e verificado.', 'when' => '08 dez', 'read' => true],
        ];
    }
}
