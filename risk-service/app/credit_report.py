"""PB-69: read an uploaded credit report for the web app.

POST /credit-report/parse   the PDF as the request body (application/pdf). Answers
                            {"readable": true, "report": {...whitelisted fields...}} or
                            {"readable": false, "reason": "image_only" | "unrecognised" | "invalid"}.
POST /credit-report/format  the same body. Answers only which sections and fields were found
                            (true/false) and the PDF type: never a value from the report. It is
                            what `php artisan credit-report:check-format` prints.

Both need the shared key, like /score. Nothing from a report is logged or kept here: the PDF
is read from the request in memory and dropped when the response is sent.
"""
from flask import Blueprint, jsonify, request

from app.score import require_key
from credit_report.parse import Unreadable, check_format, parse, public

credit_report_bp = Blueprint("credit_report", __name__)

# Uploads are capped at 10 MB in the web app; this refuses anything larger outright.
MAX_BYTES = 10 * 1024 * 1024


def _pdf_body():
    data = request.get_data(cache=False)
    if not data:
        return None, (jsonify(error="Bad Request", message="Send the PDF as the request body."), 400)
    if len(data) > MAX_BYTES:
        return None, (jsonify(error="Payload Too Large", message="The PDF is larger than 10 MB."), 413)
    return data, None


@credit_report_bp.post("/credit-report/parse")
@require_key
def parse_report():
    data, error = _pdf_body()
    if error:
        return error
    try:
        return jsonify(readable=True, report=public(parse(data)))
    except Unreadable as exc:
        return jsonify(readable=False, reason=exc.reason)


@credit_report_bp.post("/credit-report/format")
@require_key
def report_format():
    data, error = _pdf_body()
    if error:
        return error
    return jsonify(check_format(data))
