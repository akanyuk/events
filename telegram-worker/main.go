package main

import (
	"context"
	"flag"
	"fmt"
	"io"
	"log"
	"os"
	"os/signal"
	"strings"
	"syscall"
)

func main() {
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	code := run(ctx, os.Args[1:], os.Getenv, os.Stdout, os.Stderr)
	stop()
	os.Exit(code)
}

// run is the testable entry point: dependencies are injected so the CLI can be
// exercised without touching the real environment or Telegram.
func run(ctx context.Context, args []string, getenv func(string) string, stdout, stderr io.Writer) int {
	flags := flag.NewFlagSet("telegram-worker", flag.ContinueOnError)
	flags.SetOutput(stderr)
	once := flags.Bool("once", false, "run one pull/send/ack cycle and exit")
	test := flags.Bool("test", false, "send one test message and exit")
	chatID := flags.String("chat-id", "", "chat id for -test")
	text := flags.String("text", "Telegram worker test", "text for -test")
	envFile := flags.String("env-file", "", "load environment variables from a .env file")
	verbose := flags.Bool("verbose", false, "log successful sends and cycle details")

	if err := flags.Parse(args); err != nil {
		if err == flag.ErrHelp {
			return 0
		}
		return 2
	}

	lookup := getenv
	if *envFile != "" {
		values, err := LoadEnvFile(*envFile)
		if err != nil {
			fmt.Fprintf(stderr, "env file: %v\n", err)
			return 2
		}
		lookup = func(key string) string {
			if value := getenv(key); value != "" {
				return value
			}
			return values[key]
		}
	}

	cfg, err := LoadConfig(lookup)
	if err != nil {
		fmt.Fprintln(stderr, err)
		return 2
	}

	logPath := cfg.LogFile
	writer := io.Writer(stderr)
	if logPath != "" {
		file, err := os.OpenFile(logPath, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0o600)
		if err != nil {
			fmt.Fprintf(stderr, "log file: %v\n", err)
			return 2
		}
		defer file.Close()
		writer = io.MultiWriter(file, stderr)
	}
	logger := log.New(writer, "", log.LstdFlags)

	mode := "loop"
	if *once {
		mode = "once"
	}
	if *test {
		mode = "test"
	}
	if *verbose {
		logger.Printf("starting worker_id=%s site=%s interval=%s batch=%d mode=%s", cfg.WorkerID, cfg.SiteURL, cfg.PollInterval, cfg.Batch, mode)
	}

	sender := NewSender(cfg)

	if *test {
		if strings.TrimSpace(*chatID) == "" {
			logger.Printf("-chat-id is required with -test")
			return 2
		}

		if *verbose {
			logger.Printf("test: sending to chat_id=%s", *chatID)
		}
		result, err := sender.Send(ctx, "sendMessage", map[string]any{
			"chat_id":    *chatID,
			"text":       *text,
			"parse_mode": "HTML",
		})
		if err != nil {
			logger.Printf("test message failed: %v", err)
			return 1
		}
		if !result.OK {
			logger.Printf("test message rejected: %d %s", result.ErrorCode, result.Description)
			return 1
		}

		if *verbose {
			logger.Printf("test message sent: message_id=%d", result.MessageID)
		}
		fmt.Fprintf(stdout, "sent message %d\n", result.MessageID)
		return 0
	}

	worker := &Worker{
		Outbox:   NewOutboxClient(cfg),
		Sender:   sender,
		Batch:    cfg.Batch,
		Interval: cfg.PollInterval,
		Verbose:  *verbose,
		Logger:   logger,
	}

	if *once {
		if err := worker.RunOnce(ctx); err != nil {
			logger.Printf("pull failed: %v", err)
			return 1
		}
		if *verbose {
			logger.Printf("one-shot cycle complete")
		}
		return 0
	}

	if err := worker.Run(ctx); err != nil {
		logger.Printf("worker stopped: %v", err)
		return 1
	}

	if *verbose {
		logger.Printf("exited")
	}
	return 0
}
