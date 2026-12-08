package main

import (
	"context"
	"log"
	"time"
)

// Outbox is the site-side queue API.
type Outbox interface {
	Pull(ctx context.Context, limit int) ([]Post, error)
	Ack(ctx context.Context, ack Ack) error
}

// MessageSender delivers one rendered Bot API call.
type MessageSender interface {
	SendWithFallback(ctx context.Context, method string, params map[string]any) (SendResult, error)
}

// Worker pulls posts, sends them and reports the result back.
type Worker struct {
	Outbox   Outbox
	Sender   MessageSender
	Batch    int
	Interval time.Duration
	Verbose  bool
	Logger   *log.Logger
}

// RunOnce performs one pull/send/ack cycle.
func (w *Worker) RunOnce(ctx context.Context) error {
	posts, err := w.Outbox.Pull(ctx, w.batch())
	if err != nil {
		return err
	}
	if w.Verbose && len(posts) > 0 {
		w.logger().Printf("pull: %d post(s)", len(posts))
	}

	for _, post := range posts {
		result, err := w.Sender.SendWithFallback(ctx, post.Method, post.Params)
		if err != nil {
			// Do not ack: the site's lease expires and the post is retried.
			w.logger().Printf("post %d: send failed: %v", post.ID, err)
			continue
		}

		method := result.Method
		if method == "" {
			method = post.Method
		}

		ack := Ack{ID: post.ID, OK: result.OK, MessageID: result.MessageID}
		if result.OK {
			if w.Verbose {
				w.logger().Printf("post %d: sent %s message_id=%d", post.ID, method, result.MessageID)
			}
		} else {
			ack.ErrorCode = result.ErrorCode
			ack.Description = result.Description
			ack.RetryAfter = result.RetryAfter
			w.logger().Printf("post %d: rejected %s code=%d description=%q", post.ID, method, result.ErrorCode, result.Description)
		}

		if err := w.Outbox.Ack(ctx, ack); err != nil {
			w.logger().Printf("post %d: ack failed: %v", post.ID, err)
		}
	}

	return nil
}

// Run polls the site until the context is cancelled.
func (w *Worker) Run(ctx context.Context) error {
	interval := w.Interval
	if interval <= 0 {
		interval = 5 * time.Second
	}

	if w.Verbose {
		w.logger().Printf("worker started: interval=%s batch=%d", interval, w.batch())
	}
	if err := w.RunOnce(ctx); err != nil && ctx.Err() == nil {
		w.logger().Printf("pull failed: %v", err)
	}

	ticker := time.NewTicker(interval)
	defer ticker.Stop()

	for {
		select {
		case <-ctx.Done():
			if w.Verbose {
				w.logger().Printf("worker stopped")
			}
			return nil
		case <-ticker.C:
			if err := w.RunOnce(ctx); err != nil && ctx.Err() == nil {
				w.logger().Printf("pull failed: %v", err)
			}
		}
	}
}

func (w *Worker) batch() int {
	if w.Batch < 1 {
		return 10
	}
	if w.Batch > 50 {
		return 50
	}
	return w.Batch
}

func (w *Worker) logger() *log.Logger {
	if w.Logger != nil {
		return w.Logger
	}
	return log.Default()
}
