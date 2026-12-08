package main

import (
	"bytes"
	"context"
	"errors"
	"io"
	"log"
	"strings"
	"testing"
	"time"
)

type fakeOutbox struct {
	posts    []Post
	pullErr  error
	ackErrOn int64
	acks     []Ack
	pulls    int
	onPull   func()
}

func (f *fakeOutbox) Pull(ctx context.Context, limit int) ([]Post, error) {
	f.pulls++
	if f.onPull != nil {
		f.onPull()
	}
	return f.posts, f.pullErr
}

func (f *fakeOutbox) Ack(ctx context.Context, ack Ack) error {
	f.acks = append(f.acks, ack)
	if f.ackErrOn != 0 && ack.ID == f.ackErrOn {
		return errors.New("ack failed")
	}
	return nil
}

type fakeSender struct {
	result SendResult
	err    error
	calls  int
	method string
	params map[string]any
}

func (f *fakeSender) SendWithFallback(ctx context.Context, method string, params map[string]any) (SendResult, error) {
	f.calls++
	f.method = method
	f.params = params
	return f.result, f.err
}

func testWorker(outbox Outbox, sender MessageSender) *Worker {
	return &Worker{
		Outbox:   outbox,
		Sender:   sender,
		Batch:    10,
		Interval: time.Hour,
		Logger:   log.New(io.Discard, "", 0),
	}
}

func TestWorkerRunOnceAcksSuccess(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{
		{ID: 1, Method: "sendMessage", Params: map[string]any{"text": "a"}},
		{ID: 2, Method: "sendMessage", Params: map[string]any{"text": "b"}},
	}}
	sender := &fakeSender{result: SendResult{OK: true, MessageID: 99}}
	worker := testWorker(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if sender.calls != 2 {
		t.Fatalf("sender calls = %d", sender.calls)
	}
	if len(outbox.acks) != 2 {
		t.Fatalf("acks = %#v", outbox.acks)
	}
	for _, ack := range outbox.acks {
		if !ack.OK || ack.MessageID != 99 {
			t.Fatalf("ack = %#v", ack)
		}
	}
}

func TestWorkerRunOnceDoesNotAckNetworkErrors(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{err: errors.New("network down")}
	worker := testWorker(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if len(outbox.acks) != 0 {
		t.Fatalf("acks = %#v", outbox.acks)
	}
}

func TestWorkerRunOnceAcksTelegramFailure(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{result: SendResult{
		OK: false, ErrorCode: 429, Description: "Too Many Requests", RetryAfter: 12,
	}}
	worker := testWorker(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if len(outbox.acks) != 1 {
		t.Fatalf("acks = %#v", outbox.acks)
	}
	ack := outbox.acks[0]
	if ack.OK || ack.ErrorCode != 429 || ack.RetryAfter != 12 || ack.Description != "Too Many Requests" {
		t.Fatalf("ack = %#v", ack)
	}
}

func TestWorkerRunOnceContinuesAfterAckError(t *testing.T) {
	outbox := &fakeOutbox{
		posts: []Post{
			{ID: 1, Method: "sendMessage"},
			{ID: 2, Method: "sendMessage"},
		},
		ackErrOn: 1,
	}
	sender := &fakeSender{result: SendResult{OK: true, MessageID: 1}}
	worker := testWorker(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if len(outbox.acks) != 2 {
		t.Fatalf("acks = %#v", outbox.acks)
	}
}

func TestWorkerRunOnceReturnsPullError(t *testing.T) {
	outbox := &fakeOutbox{pullErr: errors.New("site down")}
	worker := testWorker(outbox, &fakeSender{})

	if err := worker.RunOnce(context.Background()); err == nil {
		t.Fatal("expected an error")
	}
}

func TestWorkerRunStopsOnContextCancel(t *testing.T) {
	ctx, cancel := context.WithCancel(context.Background())
	outbox := &fakeOutbox{onPull: cancel}
	worker := testWorker(outbox, &fakeSender{})

	done := make(chan struct{})
	go func() {
		_ = worker.Run(ctx)
		close(done)
	}()

	select {
	case <-done:
	case <-time.After(time.Second):
		t.Fatal("Run did not stop after context cancellation")
	}
	if outbox.pulls == 0 {
		t.Fatal("expected at least one pull")
	}
}

func testWorkerBuffer(outbox Outbox, sender MessageSender) (*Worker, *bytes.Buffer) {
	var buf bytes.Buffer
	return &Worker{
		Outbox:   outbox,
		Sender:   sender,
		Batch:    10,
		Interval: time.Hour,
		Logger:   log.New(&buf, "", 0),
	}, &buf
}

func TestWorkerDoesNotLogSuccessByDefault(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{result: SendResult{OK: true, MessageID: 99}}
	worker, buf := testWorkerBuffer(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if strings.Contains(buf.String(), "pull:") {
		t.Fatalf("pull logged without verbose: %s", buf.String())
	}
	if strings.Contains(buf.String(), "sent") {
		t.Fatalf("success logged without verbose: %s", buf.String())
	}
}

func TestWorkerLogsSuccessWhenVerbose(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{result: SendResult{OK: true, MessageID: 99}}
	worker, buf := testWorkerBuffer(outbox, sender)
	worker.Verbose = true

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if !strings.Contains(buf.String(), "pull: 1 post") {
		t.Fatalf("log = %s", buf.String())
	}
	if !strings.Contains(buf.String(), "post 1: sent sendMessage message_id=99") {
		t.Fatalf("log = %s", buf.String())
	}
}

func TestWorkerLogsRejection(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{result: SendResult{OK: false, ErrorCode: 429, Description: "Too Many Requests"}}
	worker, buf := testWorkerBuffer(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if !strings.Contains(buf.String(), "post 1: rejected sendMessage code=429") {
		t.Fatalf("log = %s", buf.String())
	}
}

func TestWorkerLogsSendError(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}}
	sender := &fakeSender{err: errors.New("network down")}
	worker, buf := testWorkerBuffer(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if !strings.Contains(buf.String(), "post 1: send failed: network down") {
		t.Fatalf("log = %s", buf.String())
	}
}

func TestWorkerLogsAckError(t *testing.T) {
	outbox := &fakeOutbox{posts: []Post{{ID: 1, Method: "sendMessage"}}, ackErrOn: 1}
	sender := &fakeSender{result: SendResult{OK: true, MessageID: 1}}
	worker, buf := testWorkerBuffer(outbox, sender)

	if err := worker.RunOnce(context.Background()); err != nil {
		t.Fatalf("RunOnce: %v", err)
	}
	if !strings.Contains(buf.String(), "post 1: ack failed: ack failed") {
		t.Fatalf("log = %s", buf.String())
	}
}
