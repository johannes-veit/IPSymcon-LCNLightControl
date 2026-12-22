<?php
declare(strict_types=1);

/** Pure, time-injected state machine. No Symcon calls, no infinite retries. */
final class LCNSyncEngine
{
    private const RETRY_INTERVAL = 2.0;
    private const MAX_ATTEMPTS = 2;
    private const DEADLINE = 10.0;
    private const SETTLE = 0.6;

    public static function initial(): array
    {
        return ['last'=>['lcn'=>null,'shelly'=>null], 'ready'=>false, 'goal'=>null, 'fault'=>''];
    }

    private static function goal(bool $target, string $source, float $now): array
    {
        return ['target'=>$target, 'source'=>$source, 'start'=>$now,
            'until'=>$now+self::DEADLINE, 'quiet'=>null,
            'attempts'=>['lcn'=>0,'shelly'=>0],
            'sent'=>['lcn'=>0.0,'shelly'=>0.0]];
    }

    /** Explicit intent is a user/automation command, not a feedback message.
     * Null means unknown/unreachable; it is NEVER interpreted as false.
     * A pending goal is finite. A new explicit intent supersedes it.
     * An initial mismatch follows the original LCN light, not cached Shelly state.
     */
    public static function step(array $state, ?bool $lcn, ?bool $shelly, float $now, ?array $intent = null): array
    {
        $current = ['lcn'=>$lcn, 'shelly'=>$shelly];
        $ready = $lcn !== null && $shelly !== null;
        $last = $state['last'];
        $goal = $state['goal'];
        $actions = [];

        if ($intent !== null) {
            $goal = self::goal($intent['target'], $intent['source'], $now);
            $state['fault'] = '';
        } elseif ($shelly === null && $goal !== null) {
            // The original light must remain independently operable. Do not
            // keep an old mirror transaction alive while the plug is offline.
            // A direct Visu/Panik/Timer/central command may finish on LCN alone.
            // If LCN already confirmed it, a subsequent GT2/GUS reversal wins.
            if (!in_array($goal['source'], ['explicit', 'central'], true) ||
                $lcn === $goal['target'] || $last['lcn'] === $goal['target']) {
                $goal = null;
                $state['fault'] = '';
            }
        } elseif ($goal === null && $ready) {
            if (!$state['ready']) {
                // Initial/reconnect reconciliation only when two fresh states are known.
                $state['fault'] = '';
                if ($lcn !== $shelly) $goal = self::goal($lcn, 'lcn', $now);
            } else {
                $changedL = $last['lcn'] !== $lcn;
                $changedS = $last['shelly'] !== $shelly;
                if ($changedL || $changedS) {
                    $state['fault'] = '';
                    if ($lcn !== $shelly) {
                        $source = $changedL ? 'lcn' : 'shelly'; // simultaneous tie: original light
                        $goal = self::goal($current[$source], $source, $now);
                    }
                }
            }
        } elseif ($goal !== null && $intent === null && $ready) {
            // A real reversal on the initiating endpoint supersedes a pending mirror.
            // Feedback on the commanded endpoint is not a new command. For explicit
            // commands the short transaction remains authoritative until confirmed.
            $source = $goal['source'];
            if (isset($current[$source]) && $last[$source] !== null &&
                $last[$source] !== $current[$source] && $current[$source] !== $goal['target'] &&
                $goal['attempts'][$source] === 0) {
                $goal = self::goal($current[$source], $source, $now);
                $state['fault'] = '';
            }
        }

        if ($goal !== null) {
            $target = $goal['target'];
            if ($shelly === null && $lcn === $target) {
                // A confirmed primary light is sufficient in degraded mode.
                // Reconnection creates a fresh LCN-led reconciliation instead
                // of replaying the old intent or overriding later LCN actions.
                $goal = null;
                $state['fault'] = '';
            } elseif ($ready && $lcn === $target && $shelly === $target) {
                $goal['quiet'] ??= $now;
                if ($now - $goal['quiet'] >= self::SETTLE) {
                    $goal = null;
                    $state['fault'] = '';
                }
            } elseif ($now >= $goal['until']) {
                $goal = null;
                $state['fault'] = 'Zielzustand nicht bestätigt; keine weitere Wiederholung.';
            } else {
                $goal['quiet'] = null;
                foreach ($current as $side=>$value) {
                    // Central LCN telegram is already sent. Only use an absolute
                    // LCN fallback later, if native feedback still proves ON.
                    if ($side === 'lcn' && $goal['source'] === 'central' && $now-$goal['start'] < 3.5) continue;
                    if ($value === null || $value === $target) continue;
                    if ($goal['attempts'][$side] >= self::MAX_ATTEMPTS) continue;
                    if ($goal['attempts'][$side] > 0 && $now-$goal['sent'][$side] < self::RETRY_INTERVAL) continue;
                    $goal['attempts'][$side]++;
                    $goal['sent'][$side] = $now;
                    $actions[] = [$side, $target];
                }
            }
        }
        $state['last'] = $current;
        $state['ready'] = $ready;
        $state['goal'] = $goal;
        return ['state'=>$state,'actions'=>$actions];
    }
}
