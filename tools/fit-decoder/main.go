// Command fit-decoder prints the messages of a FIT file as text for the FIT parser of RUNALYZE.
//
// The output has the format of tools/perl/fittorunalyze.pl, so both decoders can be used:
//
//	SUCCESS
//	= TYPE=0 NAME=record NUMBER=20
//	--- timestamp=765026278=2014-03-29T11:17:58Z
//	--- altitude=2620=24.0 m
//	==
//
// Each field has its raw value and its interpreted value. Strings only have a quoted value.
// Elements of an array are separated by commas. Fields without a valid value are left out.
package main

import (
	"bufio"
	"fmt"
	"io"
	"os"

	"github.com/muktihari/fit/decoder"
	"github.com/muktihari/fit/proto"
)

func main() {
	if len(os.Args) != 2 {
		fmt.Fprintln(os.Stderr, "Usage: fit-decoder FILE")
		os.Exit(2)
	}

	file, err := os.Open(os.Args[1])
	if err == nil {
		defer file.Close()
		err = decode(file, os.Stdout)
	}

	if err != nil {
		fmt.Fprintln(os.Stderr, "fit-decoder:", err)
		os.Exit(1)
	}
}

type listener func(mesg proto.Message)

func (l listener) OnMesg(mesg proto.Message) { l(mesg) }

// decode writes each message as soon as it is read, so that a truncated file keeps its valid part.
func decode(input io.Reader, output io.Writer) error {
	writer := bufio.NewWriter(output)
	defer writer.Flush()

	fit := decoder.New(
		input,
		decoder.WithIgnoreChecksum(),
		decoder.WithNoComponentExpansion(),
		decoder.WithBroadcastOnly(),
		decoder.WithMesgListener(newMessageWriter(writer)),
	)

	if _, err := fit.PeekFileHeader(); err != nil {
		return err
	}

	fmt.Fprintln(writer, "SUCCESS")

	for fit.Next() {
		if _, err := fit.Decode(); err != nil {
			return err
		}
	}

	return writer.Flush()
}
