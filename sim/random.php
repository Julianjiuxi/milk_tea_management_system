<?php
declare(strict_types=1);

/** Independent deterministic SHA-256 counter stream; never changes PHP's global RNG. */
final class SimRandom {
    private int $counter = 0;
    public function __construct(private readonly int $seed) {}
    public function uniform(): float {
        $bytes = hash('sha256',$this->seed . ':' . $this->counter++,true);
        $n = unpack('N',substr($bytes,0,4))[1];
        return ($n+0.5)/4294967296.0; // strictly between 0 and 1
    }
    public function integer(int $min,int $max): int {
        if ($max<$min) throw new LogicException('Empty random interval.');
        return $min+(int)floor($this->uniform()*($max-$min+1));
    }
    public function exponential(float $rate): float { return -log($this->uniform())/$rate; }
    public function normal(float $mean,float $stddev): float {
        return $mean+$stddev*sqrt(-2*log($this->uniform()))*cos(2*M_PI*$this->uniform());
    }
    public function take(array $values,int $count): array {
        for ($i=0;$i<$count;$i++) { $j=$this->integer($i,count($values)-1); [$values[$i],$values[$j]]=[$values[$j],$values[$i]]; }
        return array_slice($values,0,$count);
    }
}

/** Earliest timestamp, then receipt/dispatch/arrival, then insertion order. */
final class SimQueue extends SplPriorityQueue {
    public function compare(mixed $a,mixed $b): int { return ($b[0]<=>$a[0]) ?: (($b[1]<=>$a[1]) ?: ($b[2]<=>$a[2])); }
}

function sim_milliseconds(string $time): int {
    $t = new DateTimeImmutable(business_time($time),new DateTimeZone('Asia/Shanghai'));
    return (int)$t->format('U')*1000+(int)$t->format('v');
}
function sim_timestamp(int $milliseconds): string {
    $time = (new DateTimeImmutable('@'.intdiv($milliseconds,1000)))->setTimezone(new DateTimeZone('Asia/Shanghai'));
    return $time->format('Y-m-d H:i:s') . '.' . str_pad((string)($milliseconds%1000),3,'0',STR_PAD_LEFT);
}
function sim_next_arrival(int $from,SimRandom $random,array $config): int {
    $date = new DateTimeImmutable(sim_timestamp($from),new DateTimeZone('Asia/Shanghai'));
    $day = $date->format('Y-m-d');
    $open = sim_milliseconds($day.' '.$config['open'].':00');
    $close = sim_milliseconds($day.' '.$config['close'].':00');
    if ($from >= $close) { $day=$date->modify('+1 day')->format('Y-m-d'); $open=sim_milliseconds($day.' '.$config['open'].':00'); $close=sim_milliseconds($day.' '.$config['close'].':00'); }
    $candidate=max($from,$open)+max(1,(int)round($random->exponential($config['rate_per_minute'])*60000));
    if ($candidate<$close) return $candidate;
    // The next opening starts a fresh exponential wait, not a forced 07:30 arrival.
    return sim_next_arrival($close,$random,$config);
}
