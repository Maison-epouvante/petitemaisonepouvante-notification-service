<?php

namespace App\Services;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class RabbitMQService
{
    protected $connection;
    protected $channel;

    public function __construct()
    {
        if (env('RABBITMQ_ENABLED', 'true') === 'false') {
            return;
        }
        try {
            $this->connection = new AMQPStreamConnection(
                env('RABBITMQ_HOST', 'rabbitmq'),
                env('RABBITMQ_PORT', 5672),
                env('RABBITMQ_USER', 'admin'),
                env('RABBITMQ_PASSWORD', 'admin'),
                env('RABBITMQ_VHOST', '/')
            );
            $this->channel = $this->connection->channel();
        } catch (\Exception $e) {
            $this->connection = null;
            $this->channel = null;
        }
    }
    public function consume($queue, $callback)
    {
        if (!$this->channel) {
            return;
        }
        // Déclarer la queue
        $this->channel->queue_declare(
            $queue,
            false,
            true,        // durable
            false,
            false
        );

        echo " [*] En attente de messages dans la queue '{$queue}'. Pour quitter: CTRL+C\n";

        $this->channel->basic_consume(
            $queue,
            '',
            false,
            true,        // auto_ack
            false,
            false,
            $callback
        );

        while (count($this->channel->callbacks)) {
            try {
                $this->channel->wait(null, false, 5.0);
            } catch (\PhpAmqpLib\Exception\AMQPTimeoutException $e) {
                // Timeout is normal, keep waiting
                continue;
            } catch (\Error|\ErrorException $e) {
                // SOCKET_EAGAIN means try again (non-blocking socket read)
                if (strpos($e->getMessage(), 'SOCKET_EAGAIN') !== false
                    || strpos($e->getMessage(), 'EAGAIN') !== false) {
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Fermer la connexion
     */
    public function close()
    {
        $this->channel->close();
        $this->connection->close();
    }

    public function __destruct()
    {
        if ($this->channel && $this->connection) {
            $this->close();
        }
    }
}
