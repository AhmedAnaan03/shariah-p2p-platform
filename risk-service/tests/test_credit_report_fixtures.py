"""PB-69: the web app's fake credit report answers (web/tests/fixtures/credit-reports/) are
exactly what the parser returns for the generated SAMPLE reports. Laravel's tests run without
Python, so this is what keeps their fakes honest: change the parser or the generator and this
fails until `python -m credit_report.fixtures` is run again."""
import pytest

from credit_report import fixtures, generate


@pytest.mark.parametrize("variant", generate.VARIANTS)
def test_tc_69_p24_the_web_apps_fixture_matches_the_parser(variant):
    path = fixtures.OUT / f"{variant}.json"
    assert path.exists(), f"Run python -m credit_report.fixtures to create {path.name}"
    assert path.read_text() == fixtures.render(variant)


def test_tc_69_p25_every_fixture_is_for_a_fictional_a99_person():
    for variant in generate.VARIANTS:
        answer = fixtures.answer(variant)
        if answer["readable"]:
            assert answer["report"]["national_id"].startswith("A99")


def test_tc_69_p26_the_generator_can_write_the_pdf_to_stdout_for_the_web_app(capsysbinary):
    """`--out -`: the PDF on stdout and the summary on stderr (demo:make-credit-report reads it)."""
    import json

    from credit_report.parse import parse

    assert generate.main(["--out", "-", "--name", "Aisha Mohamed Ibrahim", "--dob", "1990-03-12", "--nid", "A990001",
                          "--report-date", "2026-11-30", "--variant", "overdue"]) == 0
    out, err = capsysbinary.readouterr()
    assert out.startswith(b"%PDF")
    assert json.loads(err)["variant"] == "overdue"
    assert parse(out)["national_id"] == "A990001"


def test_tc_69_p27_the_format_fixture_matches_and_holds_no_value():
    path = fixtures.OUT / "format-clean.json"
    assert path.read_text() == fixtures.render_format()
    for person_value in ("AISHA", "A990001", "1990", "W-0000"):
        assert person_value not in path.read_text()
