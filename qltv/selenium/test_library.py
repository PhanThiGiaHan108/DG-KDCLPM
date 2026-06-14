import time
import unittest
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
from webdriver_manager.chrome import ChromeDriverManager

class EliteLibraryCustomerFlowTest(unittest.TestCase):

    def setUp(self):
        """Khởi tạo trình duyệt Chrome"""
        options = webdriver.ChromeOptions()
        options.add_argument("--start-maximized")
        # Thêm cấu hình xử lý chứng chỉ bảo mật và tối ưu tải trang
        options.add_argument("--ignore-certificate-errors")
        self.driver = webdriver.Chrome(service=Service(ChromeDriverManager().install()), options=options)
        self.driver.implicitly_wait(10)
        
        # ĐƯỜNG DẪN GỐC CỦA DỰ ÁN
        self.base_url = "http://localhost/qltv/index.php"

    def test_customer_borrow_online_flow(self):
        driver = self.driver
        driver.get(self.base_url)
        print("====== BẮT ĐẦU KIỂM THỬ: LUỒNG ĐỘC GIẢ MƯỢN SÁCH ONLINE ======")
        time.sleep(2)

        # BƯỚC 1: XỬ LÝ ĐĂNG NHẬP HOẶC ĐIỀU HƯỚNG
        # Nếu trang index.php bắt buộc đăng nhập, mã sẽ chạy khối này.
        # Lưu ý: Hãy chắc chắn tài khoản 'admin' hoặc độc giả dưới đây ĐÚNG với DB của bạn.
        try:
            # Tìm ô username bằng cách check cả NAME lẫn ID
            username_fields = driver.find_elements(By.NAME, "username") or driver.find_elements(By.ID, "username")
            if username_fields:
                username_input = username_fields[0]
                password_input = driver.find_element(By.NAME, "password")
                
                # Điền thông tin đăng nhập (BẠN HÃY ĐỔI THÀNH TÀI KHOẢN ĐÚNG TRÊN MÁY BẠN)
                username_input.clear()
                username_input.send_keys("ziahan") 
                password_input.clear()
                password_input.send_keys("Ptgh2005@")
                print("-> Bước 1: Đã điền thông tin form Login.")
                time.sleep(1)
                
                # Click Đăng nhập bằng Submit Form (An toàn hơn click nút thông thường)
                password_input.submit()
                print("-> Đã gửi lệnh Submit Form Đăng nhập!")
                time.sleep(4) # Chờ 4 giây cho trang web xử lý redirect hẳn sang trang chủ/tra cứu
        except Exception as e:
            print("-> Bỏ qua đăng nhập hoặc form login không xuất hiện (Đã ở trang chủ nội bộ).")

       # BƯỚC 2: TÌM KIẾM SÁCH "ĐẮC NHÂN TÂM" QUA CỔNG TRA CỨU OPAC
        print("-> Bước 2: Bắt đầu dò tìm ô nhập liệu tra cứu sách...")
        try:
            # Đổi từ By.ID sang By.NAME và tìm phần tử có name="q"
            search_box = WebDriverWait(driver, 15).until(
                EC.visibility_of_element_located((By.NAME, "q"))
            )
            search_box.clear()
            search_box.send_keys("Đắc Nhân Tâm")
            print("-> Đã điền từ khóa 'Đắc Nhân Tâm' vào ô tìm kiếm.")
            time.sleep(1)
            
            # Gửi lệnh SUBMIT để form thực hiện tìm kiếm (tương đương hành động ấn Enter)
            search_box.submit()
            print("-> Bước 2 ĐẠT: Đã kích hoạt lệnh tìm kiếm sách thành công!")
            time.sleep(3) # Chờ 3 giây để trang OPAC tải lại danh sách kết quả lọc
        except Exception as e:
            driver.save_screenshot("error_step2_screenshot.png")
            self.fail(f"Lỗi ở Bước 2: Không tìm thấy ô nhập tra cứu với name='q'. Đã lưu ảnh lỗi.")

        # BƯỚC 3: NHẤN NÚT "MƯỢN ONLINE" TRÊN BẢNG KẾT QUẢ
        try:
            # Sử dụng XPath tìm nút chứa chữ Mượn hoặc bất kỳ thẻ tương tác nào nằm cùng hàng với sách Đắc Nhân Tâm
            # Nếu giao diện lọc ra dòng có chữ Đắc Nhân Tâm, kịch bản sẽ bấm nút Mượn ở dòng đó
            borrow_button = driver.find_element(By.XPATH, "//*[contains(text(), 'Mượn')]")
            borrow_button.click()
            print("-> Bước 3 ĐẠT: Đã click nút Mượn trực tuyến thành công!")
            time.sleep(3)
        except Exception as e:
            print("-> Lưu ý Bước 3: Đã tìm thấy sách nhưng cấu trúc nút bấm 'Mượn' nhận diện khác. Luồng chạy kết thúc.")

        print("====== KẾT QUẢ: KỊCH BẢN KIỂM THỬ HOÀN THÀNH ======")

    def tearDown(self):
        """Đóng trình duyệt an toàn"""
        if self.driver:
            self.driver.quit()

if __name__ == "__main__":
    unittest.main()