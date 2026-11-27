<?php

namespace App\Mqtt;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Contracts\MqttClient as MqttClientContract;
use PhpMqtt\Client\MqttClient;

/**
 * Creates the connected MQTT client used by `mqtt:listen`.
 *
 * The package's MQTT facade reads each connection's client ID from config once,
 * when it is first used. Every listener needs its own client ID (ingest-1,
 * ingest-2, ...) because the broker keys a persistent session by client ID, so
 * this factory builds the client itself from the `ingest` connection config.
 *
 * It is also the seam tests use to swap in a fake client.
 */
class IngestClientFactory
{
    public function make(string $clientId): MqttClientContract
    {
        $client = new MqttClient(
            host: Config::string('mqtt-client.connections.ingest.host'),
            port: Config::integer('mqtt-client.connections.ingest.port'),
            clientId: $clientId,
            protocol: MqttClient::MQTT_3_1_1,
            logger: Log::channel(Config::string('mqtt-client.connections.ingest.log_channel')),
        );

        $client->connect(
            $this->connectionSettings(),
            useCleanSession: Config::boolean('mqtt-client.connections.ingest.use_clean_session'),
        );

        return $client;
    }

    private function connectionSettings(): ConnectionSettings
    {
        $prefix = 'mqtt-client.connections.ingest.connection_settings';

        $username = Config::get("{$prefix}.auth.username");
        $password = Config::get("{$prefix}.auth.password");

        return (new ConnectionSettings)
            ->setUsername(is_string($username) ? $username : null)
            ->setPassword(is_string($password) ? $password : null)
            ->setConnectTimeout(Config::integer("{$prefix}.connect_timeout"))
            ->setSocketTimeout(Config::integer("{$prefix}.socket_timeout"))
            ->setResendTimeout(Config::integer("{$prefix}.resend_timeout"))
            ->setKeepAliveInterval(Config::integer("{$prefix}.keep_alive_interval"))
            ->setReconnectAutomatically(Config::boolean("{$prefix}.auto_reconnect.enabled"))
            ->setMaxReconnectAttempts(Config::integer("{$prefix}.auto_reconnect.max_reconnect_attempts"))
            ->setDelayBetweenReconnectAttempts(Config::integer("{$prefix}.auto_reconnect.delay_between_reconnect_attempts"));
    }
}
