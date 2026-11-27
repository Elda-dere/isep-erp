<?php

namespace App\Services;

class NetworkService
{
    /**
     * Detect local IPv4 addresses, prioritized by:
     * 1. Physical Wi-Fi adapter with Default Gateway
     * 2. Physical Ethernet adapter with Default Gateway
     * 3. Typical LAN ranges (192.168.1.x, 192.168.0.x, etc.)
     * 4. Virtual adapters (VMware, VirtualBox)
     *
     * @return array{primary: string, available: string[]}
     */
    public static function detectLocalIps(): array
    {
        $output = [];
        @exec('ipconfig', $output);

        $adapters = [];
        $currentAdapter = '';
        $currentIp = null;
        $currentHasGateway = false;

        $flush = function () use (&$adapters, &$currentAdapter, &$currentIp, &$currentHasGateway) {
            if ($currentIp) {
                $isVirtual = (bool) preg_match('/(vmware|virtual|vbox|vethernet|loopback)/i', $currentAdapter);
                $isWifi = (bool) preg_match('/(wireless|wi-fi|wlan)/i', $currentAdapter);
                $isEthernet = (bool) preg_match('/ethernet/i', $currentAdapter) && ! $isVirtual;

                $adapters[] = [
                    'name' => $currentAdapter,
                    'ip' => $currentIp,
                    'has_gateway' => $currentHasGateway,
                    'is_virtual' => $isVirtual,
                    'is_wifi' => $isWifi,
                    'is_ethernet' => $isEthernet,
                ];
            }
            $currentIp = null;
            $currentHasGateway = false;
        };

        foreach ($output as $rawLine) {
            $line = trim($rawLine);

            // New adapter section starts with non-indented line ending in ":"
            if (! str_starts_with($rawLine, ' ') && ! str_starts_with($rawLine, "\t") && str_ends_with($line, ':')) {
                $flush();
                $currentAdapter = rtrim($line, ':');
                continue;
            }

            if (preg_match('/IPv4 Address.*:\s*([0-9\.]+)/', $line, $matches)) {
                $ip = trim($matches[1]);
                if (! str_starts_with($ip, '127.') && ! str_starts_with($ip, '169.254.')) {
                    $currentIp = $ip;
                }
            }

            if (preg_match('/Default Gateway.*:\s*([0-9\.]+)/', $line, $matches)) {
                $gw = trim($matches[1]);
                if (! empty($gw) && $gw !== '0.0.0.0') {
                    $currentHasGateway = true;
                }
            }
        }
        $flush();

        // Score adapters
        usort($adapters, function ($a, $b) {
            $scoreA = 0;
            $scoreB = 0;

            if ($a['is_wifi']) $scoreA += 1000;
            if ($b['is_wifi']) $scoreB += 1000;

            if ($a['is_ethernet']) $scoreA += 500;
            if ($b['is_ethernet']) $scoreB += 500;

            if ($a['has_gateway']) $scoreA += 300;
            if ($b['has_gateway']) $scoreB += 300;

            if ($a['is_virtual']) $scoreA -= 2000;
            if ($b['is_virtual']) $scoreB -= 2000;

            return $scoreB <=> $scoreA;
        });

        $uniqueIps = [];
        foreach ($adapters as $adapter) {
            if (! in_array($adapter['ip'], $uniqueIps, true)) {
                $uniqueIps[] = $adapter['ip'];
            }
        }

        $primary = $uniqueIps[0] ?? '127.0.0.1';

        return [
            'primary' => $primary,
            'available' => $uniqueIps,
        ];
    }
}
