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
