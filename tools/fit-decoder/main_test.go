package main

import (
	"bytes"
	"os"
	"strings"
	"testing"
)

func readTestFile(t *testing.T, name string) []byte {
	t.Helper()

	content, err := os.ReadFile("../../tests/testfiles/fit/" + name)
	if err != nil {
		t.Fatal(err)
	}

	return content
}

func decodeTestFile(t *testing.T, name string) string {
	t.Helper()

	var output bytes.Buffer
	if err := decode(bytes.NewReader(readTestFile(t, name)), &output); err != nil {
		t.Fatal(err)
	}

	return output.String()
}

func TestFieldsHaveRawAndInterpretedValues(t *testing.T) {
	for _, test := range []struct{ description, file, line string }{
		{"date", "Standard.fit", "--- time_created=765026278=2014-03-29T11:17:58Z\n"},
		{"sub-field with a product name", "Standard.fit", "--- garmin_product=1018=fr310xt\n"},
		{"scaled number", "Standard.fit", "--- software_version=450=4.50\n"},
		{"unnamed field", "Standard.fit", "--- unknown0=11986=11986\n"},
		{"developer field", "FR920xt-with-Stryd.fit", "--- 0_0_Power="},
		{"undocumented message", "FR265-with-self-evaluation.fit", "NAME=battery NUMBER=104\n"},
		{"array without units", "FR70-intervals.fit", "--- compressed_speed_distance=72=72,208,2\n"},
		{"time from a compressed header", "FR70-intervals.fit", "--- timestamp=738571965=2013-05-27T06:52:45Z\n"},
		{"crank revolutions of a ride", "IPBike-cadence.fit", "--- total_cycles=5350=5350 cycles\n"},
	} {
		t.Run(test.description, func(t *testing.T) {
			if !strings.Contains(decodeTestFile(t, test.file), test.line) {
				t.Errorf("%q not found in the output for %s", test.line, test.file)
			}
		})
	}
}

func TestTruncatedFileKeepsMessagesBeforeTheEnd(t *testing.T) {
	content := readTestFile(t, "Standard.fit")
	var output bytes.Buffer

	if err := decode(bytes.NewReader(content[:len(content)/2]), &output); err == nil {
		t.Error("expected an error for a truncated file")
	}

	if !strings.HasPrefix(output.String(), "SUCCESS\n") || strings.Count(output.String(), "NAME=record") < 100 {
		t.Error("expected the messages before the end of the file")
	}
}

func TestFileWithWrongChecksumIsRead(t *testing.T) {
	content := readTestFile(t, "Standard.fit")
	content[len(content)-1] ^= 0xFF

	if err := decode(bytes.NewReader(content), &bytes.Buffer{}); err != nil {
		t.Error(err)
	}
}

func TestOtherFormatsAreRejectedWithoutOutput(t *testing.T) {
	var output bytes.Buffer

	if err := decode(strings.NewReader("<?xml version=\"1.0\"?><gpx></gpx>"), &output); err == nil {
		t.Error("expected an error for a file in another format")
	}

	if output.Len() != 0 {
		t.Errorf("unexpected output %q", output.String())
	}
}
