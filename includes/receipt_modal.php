<div class="modal-backdrop" id="receipt-modal" aria-hidden="true">
    <div class="receipt-modal-card" role="dialog" aria-modal="true" aria-labelledby="receipt-modal-title">
        <button type="button" class="modal-close-button" data-close-receipt aria-label="Close receipt modal">&times;</button>

        <div class="receipt-header">
            <div class="receipt-brand">
                <span class="portal-logo portal-logo-lg">A</span>
                <div>
                    <p class="receipt-school-name">AGAPE Academy</p>
                    <h2 id="receipt-modal-title">Official Payment Receipt</h2>
                </div>
            </div>
            <div class="receipt-meta">
                <div>
                    <span class="receipt-label">Receipt Number</span>
                    <strong id="receipt-number">—</strong>
                </div>
                <div>
                    <span class="receipt-label">Date</span>
                    <strong id="receipt-date">—</strong>
                </div>
            </div>
        </div>

        <div class="receipt-grid">
            <div class="receipt-section">
                <h3>Student Information</h3>
                <dl>
                    <div>
                        <dt>Student Name</dt>
                        <dd id="receipt-student-name">—</dd>
                    </div>
                    <div>
                        <dt>Student ID</dt>
                        <dd id="receipt-student-id">—</dd>
                    </div>
                    <div>
                        <dt>Grade Level</dt>
                        <dd id="receipt-grade-level">—</dd>
                    </div>
                </dl>
            </div>

            <div class="receipt-section">
                <h3>Payment Details</h3>
                <dl>
                    <div>
                        <dt>Description</dt>
                        <dd id="receipt-description">—</dd>
                    </div>
                    <div>
                        <dt>Amount Paid</dt>
                        <dd id="receipt-amount" class="receipt-amount-paid">—</dd>
                    </div>
                    <div>
                        <dt>Payment Method</dt>
                        <dd id="receipt-payment-method">
                            <span class="receipt-bank-icon">BK</span>
                            <span id="receipt-payment-method-text">—</span>
                        </dd>
                    </div>
                    <div>
                        <dt>Transaction ID</dt>
                        <dd id="receipt-transaction-id">—</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</div>
