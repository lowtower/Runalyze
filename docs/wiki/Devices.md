# Devices

Notes on device support, focused on the Garmin FIT import that this fork was
built around. For other devices, see the [supported formats](Features.md#imports).
`*.ttbin` files of TomTom watches need an
[additional program](../lamp-installation.md#tomtom-files) on a server.

## Garmin watches

The preceding fork was used with a Forerunner 45S and a Fenix 6. The automatic
tests import files of the Forerunner 70, 265, 630, 735XT and 920XT and the
Fenix 2 and 3. FIT files of other devices should work too, because the format is
the same.

## Imported FIT attributes

The fork imports a wide range of FIT attributes beyond the base release:

- Training effects: total aerobic, total anaerobic, training effect benefit
  (1=Recovery … 7=Sprint)
- Respiration rate (average, maximum) and continuous respiration rate
- Performance condition (continuous value, and values at the start and the end)
- Temperature: session average, battery recordings average, or average of
  stored track/continuous-data temperatures (in this priority)
- Lactate threshold heart rate and lactate threshold pace
- Total ascent/descent (device-original values)
- Recovery time, VO2max, performance conditions, HRV
- Sweat loss (ml), calories in rest
- Training load peak
- Heart rate zones, which have priority over the zones of the sport. The time in
  each zone that the device has calculated is stored, but not displayed
- Self-evaluation: feeling and perceived effort (Fenix firmware 19.20+,
  self-evaluation must be enabled on the watch)
- Swim data: strokes, SWOLF, rest laps, lanes
- Strength training: sets, weight, repetitions, exercise names
- Run/Walk recognition and PacePro plans ("Pace Goal")
- Custom workout targets: pace, heart rate, cadence, power

Missing heart rates or altitudes in FIT/GPX files no longer fail the import:
`NULL` values are filled instead.

## Detection of activity types

The import recognizes these activity types if your sport has a type with the
shortcut:

| Shortcut | Type | Trigger (perceived effort / feel) |
| --- | --- | --- |
| `IT` | Interval training | at least 3 interval laps with 2 recovery laps, also in files that are not FIT files |
| `RG` | Regeneration run | effort = 1 (very light), feel = 5 (very strong) |
| `TR` | Tempo run | effort = 10 (maximum), feel = 1 (very weak) |
| `GA` | Basic endurance | effort = 1, feel = 4 (strong) |
| `PG` | Pace Goal | Garmin PacePro plan present |

If none of them applies, the name of a FIT workout selects the activity type with
the same name.

## Swimming

- Rest laps (LAP button during breaks) are marked as "rest", excluded from
  laps widgets and SWOLF calculation; activity time is the real swimming
  time.
- The laps table shows strokes/lane, SWOLF, SWOLF cycles, total lanes and
  total strokes per active lane.
- A separate table shows 100-meter intervals with pace, SWOLF, strokes and
  the difference to the previous interval.
- With a HRM-Run sensor, continuous respiration rate diagrams are available.

## Strength training

Sets (active and rest) are stored as laps with duration; weight, repetitions
and exercise names are shown in the laps window.

## Bouldering / climbing

Bouldering and indoor climbing are recognised on import. Route
count/difficulty, rest times and some other values are not imported yet.
