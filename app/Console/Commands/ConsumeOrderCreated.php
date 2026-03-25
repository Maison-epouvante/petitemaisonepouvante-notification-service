<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Services\RabbitMQService;
use Illuminate\Console\Command;

class ConsumeOrderCreated extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rabbitmq:consume-order-created';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Consommer les événements order.created depuis RabbitMQ';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Démarrage du consumer order.created...');

        try {
            $rabbitMQ = new RabbitMQService();

            $callback = function ($msg) {
                $data = json_decode($msg->body, true);
                
                $this->info("Message reçu pour la commande #{$data['order_id']}");
                
                try {
                    // Traiter la notification (ici simulation d'envoi d'email)
                    $this->processOrderNotification($data);
                    
                    $this->info("✓ Notification traitée pour la commande #{$data['order_id']}");
                } catch (\Exception $e) {
                    $this->error("Erreur lors du traitement: " . $e->getMessage());
                    \Log::error("Erreur traitement order.created", [
                        'order_id' => $data['order_id'] ?? null,
                        'error' => $e->getMessage()
                    ]);
                }
            };

            $rabbitMQ->consume('order.created', $callback);
        } catch (\Exception $e) {
            $this->error("Erreur du consumer: " . $e->getMessage());
            return 1;
        }

        return 0;
    }

    /**
     * Traiter la notification de commande et la sauvegarder en base
     */
    protected function processOrderNotification($orderData)
    {
        $orderId    = $orderData['order_id'];
        $userId     = $orderData['user_id'];
        $total      = number_format((float) $orderData['total'], 2, ',', ' ');
        $itemsCount = count($orderData['items'] ?? []);
        $createdAt  = $orderData['created_at'] ?? now();

        $itemLines = '';
        foreach ($orderData['items'] ?? [] as $item) {
            $itemName  = $item['name'] ?? "Produit #{$item['product_id']}";
            $itemPrice = number_format((float) $item['price'], 2, ',', ' ');
            $itemLines .= "  • {$itemName} × {$item['quantity']} — {$itemPrice}€\n";
        }

        $message = "Commande #{$orderId} passée le " . date('d/m/Y à H:i', strtotime($createdAt)) . "\n"
            . "Montant total : {$total}€\n"
            . "{$itemsCount} article(s) :\n"
            . $itemLines;

        Notification::create([
            'user_id'    => $userId,
            'title'      => "Commande #{$orderId} confirmée 🎃",
            'message'    => trim($message),
            'order_id'   => $orderId,
            'order_data' => $orderData,
            'is_read'    => false,
        ]);

        \Log::info("✅ Notification créée pour la commande #{$orderId} (user #{$userId})");

        $this->line("  → Notification enregistrée pour l'utilisateur #{$userId}");
        $this->line("  → Montant total : {$total}€ — {$itemsCount} article(s)");
    }
}
