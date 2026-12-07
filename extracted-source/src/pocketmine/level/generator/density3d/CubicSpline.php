<?php

/*
 * Cubic spline interpolation adapted from PowerNukkitX:
 * https://github.com/PowerNukkitX/PowerNukkitX
 *
 * Original algorithm: org.powernukkitx.level.generator.densityfunction.CubicSpline
 * PowerNukkitX is licensed under GNU LGPL version 3.
 * This PHP adaptation is distributed under the same license.
 */

namespace pocketmine\level\generator\density3d;

/**
 * Piecewise cubic Hermite spline used to combine climate and terrain factors.
 *
 * Points are arrays: [location, value, derivative]. A value may be a number
 * or a callable receiving the original input, which permits nested splines.
 *
 * Compatible with PHP 7.2.
 */
class CubicSpline{

    /** @var callable|string */
    private $coordinate;
    /** @var float[] */
    private $locations = [];
    /** @var array */
    private $values = [];
    /** @var float[] */
    private $derivatives = [];
    /** @var float */
    private $minimum;
    /** @var float */
    private $maximum;

    /**
     * @param callable|string $coordinate Maps the input object to the spline axis, or names an array key.
     * @param array $points List of [location, value, derivative] tuples.
     */
    public function __construct($coordinate, array $points){
        if(!is_callable($coordinate) and !is_string($coordinate)){
            throw new \\InvalidArgumentException("Spline coordinate must be callable or an array key");
        }
        if(count($points) < 2){
            throw new \InvalidArgumentException("CubicSpline needs at least two points");
        }

        usort($points, function($a, $b){
            return $a[0] <=> $b[0];
        });

        $this->coordinate = $coordinate;
        $this->minimum = INF;
        $this->maximum = -INF;
        $previousLocation = null;

        foreach($points as $point){
            if(!is_array($point) or count($point) !== 3){
                throw new \InvalidArgumentException("Each spline point must contain location, value and derivative");
            }

            $location = (float) $point[0];
            $value = $point[1];
            $derivative = (float) $point[2];
            if(!is_finite($location) or !is_finite($derivative)){
                throw new \InvalidArgumentException("Spline locations and derivatives must be finite");
            }
            if($previousLocation !== null and $location <= $previousLocation){
                throw new \InvalidArgumentException("Spline locations must be unique");
            }
            if(!is_callable($value) and !($value instanceof self) and !is_numeric($value)){
                throw new \InvalidArgumentException("Spline values must be numeric or callable");
            }

            if($value instanceof self or is_callable($value) or is_numeric($value)){
                $storedValue = $value;
            }else{
                throw new \\InvalidArgumentException("Spline values must be numeric or callable");
            }

            $bounds = $this->getValueBounds($value);
            $this->minimum = min($this->minimum, $bounds[0]);
            $this->maximum = max($this->maximum, $bounds[1]);
            $this->locations[] = $location;
            $this->values[] = $storedValue;
            $this->derivatives[] = $derivative;
            $previousLocation = $location;
        }
    }

    /**
     * @param callable $coordinate
     * @param array $points
     * @return CubicSpline
     */
    public static function create($coordinate, array $points) : self{
        return new self($coordinate, $points);
    }

    /**
     * @param mixed $input
     */
    public function apply($input) : float{
        $x = (float) (is_string($this->coordinate) ? $input[$this->coordinate] : call_user_func($this->coordinate, $input));
        $range = $this->findRange($x);

        if($range < 0){
            return $this->linearExtend($x, $this->locations[0], $this->resolveValue($this->values[0], $input), $this->derivatives[0]);
        }

        $last = count($this->locations) - 1;
        if($range === $last){
            return $this->linearExtend($x, $this->locations[$last], $this->resolveValue($this->values[$last], $input), $this->derivatives[$last]);
        }

        $location0 = $this->locations[$range];
        $location1 = $this->locations[$range + 1];
        $distance = $location1 - $location0;
        $t = ($x - $location0) / $distance;
        $value0 = (float) $this->resolveValue($this->values[$range], $input);
        $value1 = (float) $this->resolveValue($this->values[$range + 1], $input);
        $valueDistance = $value1 - $value0;
        $p = $this->derivatives[$range] * $distance - $valueDistance;
        $q = -$this->derivatives[$range + 1] * $distance + $valueDistance;

        return $value0 + $t * $valueDistance + $t * (1.0 - $t) * ($p + $t * ($q - $p));
    }

    private function resolveValue($value, $input){
        if($value instanceof self){
            return $value->apply($input);
        }
        if(is_callable($value)){
            return call_user_func($value, $input);
        }
        return (float) $value;
    }

    private function linearExtend($location, $pointLocation, $pointValue, $derivative) : float{
        return $derivative == 0.0
            ? (float) $pointValue
            : (float) $pointValue + $derivative * ($location - $pointLocation);
    }

    private function findRange($x) : int{
        $minimum = 0;
        $length = count($this->locations);

        while($length > 0){
            $half = $length >> 1;
            $middle = $minimum + $half;
            if($x < $this->locations[$middle]){
                $length = $half;
            }else{
                $minimum = $middle + 1;
                $length -= $half + 1;
            }
        }

        return $minimum - 1;
    }

    /**
     * @return float[]
     */
    private function getValueBounds($value) : array{
        if($value instanceof self){
            return [$value->minValue(), $value->maxValue()];
        }
        $number = (float) $value;
        return [$number, $number];
    }

    public function minValue() : float{
        return $this->minimum;
    }

    public function maxValue() : float{
        return $this->maximum;
    }

    /**
     * Creates a constant spline value callback.
     */
    public static function constant($value) : callable{
        $number = (float) $value;
        return function($input) use ($number){
            return $number;
        };
    }
}
